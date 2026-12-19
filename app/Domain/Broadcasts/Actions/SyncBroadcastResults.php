<?php

namespace App\Domain\Broadcasts\Actions;

use App\Domain\Agents\Data\AgentData;
use App\Domain\Broadcasts\Jobs\ClassifyReplies;
use App\Domain\Broadcasts\Models\Broadcast;
use App\Domain\Broadcasts\Models\BroadcastRecipient;
use App\Domain\Broadcasts\Support\SentimentClassifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Brings the result of the messages sent from n8n's database: delivery
 * statuses (estados_mensaje, by Meta's message ID) and the first thing each
 * lead wrote back (the agent's memory). It runs before broadcasts or their
 * results are shown, like SyncLeads; replies then get their sentiment in a
 * queued job.
 *
 * Runs under the tenant scope: it only touches the tenant's recipients, and
 * reads n8n only by their own message IDs and sessions.
 */
final class SyncBroadcastResults
{
    /** Days after sending in which statuses are still expected. */
    private const int STATUS_DAYS = 30;

    /** Days after sending in which a message from the lead counts as a reply. */
    public const int REPLY_DAYS = 7;

    private const array RANK = [BroadcastRecipient::SENT => 1, BroadcastRecipient::DELIVERED => 2, BroadcastRecipient::READ => 3];

    public function __construct(
        private readonly AgentData $data,
        private readonly SentimentClassifier $classifier,
    ) {}

    public function handle(): void
    {
        try {
            $this->statuses();
            $this->replies();
        } catch (Throwable $e) {
            // The n8n database may be unreachable: show what is already known.
            Log::warning('No se pudieron leer los resultados de las difusiones', ['error' => $e->getMessage()]);
        }

        $this->classify();
    }

    private function statuses(): void
    {
        BroadcastRecipient::query()
            ->whereIn('status', [BroadcastRecipient::SENT, BroadcastRecipient::DELIVERED])
            ->whereNotNull('wamid')->where('sent_at', '>', now()->subDays(self::STATUS_DAYS))
            ->select(['id', 'wamid', 'status'])
            ->chunkById(1000, function ($recipients): void {
                $byWamid = $recipients->keyBy('wamid');
                $changes = [];

                foreach ($this->data->messageStatuses(array_values($byWamid->keys()->all())) as $status) {
                    $recipient = $byWamid[$status['wamid']];
                    $change = $changes[$recipient->id] ?? ['status' => $recipient->status];

                    if ($status['estado'] === BroadcastRecipient::FAILED) {
                        $change = [...$change, 'failed' => true, 'failed_at' => $status['momento'], 'error_code' => $status['codigo'], 'error' => $status['error']];
                    } elseif (isset(self::RANK[$status['estado']])) {
                        $change[$status['estado'].'_at'] = $status['momento'];
                        if (self::RANK[$status['estado']] > self::RANK[$change['status']]) {
                            $change['status'] = $status['estado'];
                        }
                    }

                    $changes[$recipient->id] = $change;
                }

                foreach ($changes as $id => $change) {
                    // Meta reports "failed" for messages it accepted but could not deliver.
                    if (($change['failed'] ?? false) && $change['status'] !== BroadcastRecipient::READ) {
                        $change['status'] = BroadcastRecipient::FAILED;
                        $change['error'] = isset($change['error']) ? mb_substr($change['error'], 0, 500) : null;
                    } else {
                        unset($change['failed_at'], $change['error_code'], $change['error']);
                    }
                    unset($change['failed'], $change['sent_at']);

                    BroadcastRecipient::query()->whereKey($id)->update($change);
                }
            });
    }

    private function replies(): void
    {
        BroadcastRecipient::query()->with('broadcast:id,phone_number_id')
            ->whereIn('status', [BroadcastRecipient::SENT, BroadcastRecipient::DELIVERED, BroadcastRecipient::READ])
            ->whereNull('replied_at')
            ->where('sent_at', '>', now()->subDays(self::REPLY_DAYS + 1))
            ->select(['id', 'broadcast_id', 'telefono', 'sent_at'])
            ->orderBy('id')
            ->chunk(1000, function ($recipients): void {
                // A lead in two recent broadcasts: its reply goes to the latest one.
                $latest = [];
                foreach ($recipients as $recipient) {
                    $session = $recipient->broadcast->phone_number_id.':'.$recipient->telefono;
                    if (! isset($latest[$session]) || $recipient->sent_at > $latest[$session]->sent_at) {
                        $latest[$session] = $recipient;
                    }
                }

                $since = array_map(fn (BroadcastRecipient $r) => (string) $r->sent_at?->toIso8601String(), $latest);

                foreach ($this->data->firstRepliesAfter($since) as $session => $reply) {
                    $recipient = $latest[$session];
                    $at = CarbonImmutable::parse($reply['creado']);

                    if ($recipient->sent_at !== null && $at->lessThanOrEqualTo($recipient->sent_at->addDays(self::REPLY_DAYS))) {
                        BroadcastRecipient::query()->whereKey($recipient->id)
                            ->update(['replied_at' => $at, 'reply' => mb_substr($reply['texto'], 0, 2000)]);
                    }
                }
            });
    }

    private function classify(): void
    {
        if (! $this->classifier->isConfigured()) {
            return;
        }

        $broadcasts = BroadcastRecipient::query()->whereNotNull('replied_at')->whereNull('sentiment')->where('reply', '!=', '')
            ->where('replied_at', '>', now()->subDays(self::STATUS_DAYS))
            ->distinct()->pluck('broadcast_id');

        foreach ($broadcasts as $id) {
            // One job per broadcast at a time, however often the pages are opened.
            if (Cache::add('broadcast-sentiment:'.$id, true, 120)) {
                ClassifyReplies::dispatch((int) $id);
            }
        }
    }
}
