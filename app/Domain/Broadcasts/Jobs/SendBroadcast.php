<?php

namespace App\Domain\Broadcasts\Jobs;

use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Models\Agent;
use App\Domain\Broadcasts\Meta\MetaClient;
use App\Domain\Broadcasts\Meta\MetaException;
use App\Domain\Broadcasts\Models\Broadcast;
use App\Domain\Broadcasts\Models\BroadcastRecipient;
use App\Domain\Broadcasts\Support\BroadcastVariables;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the pending messages of a broadcast, one by one. It works for a
 * while and queues itself again until none is left, so a long broadcast
 * never exceeds the worker's timeout and can be canceled in between.
 *
 * The tenant comes with the job (Laravel Context, see TenantContext).
 */
class SendBroadcast implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 55;

    /** Seconds of sending before handing over to a new job. */
    private const int BUDGET = 35;

    public function __construct(public readonly int $broadcastId) {}

    public function handle(MetaClient $meta, AgentData $data): void
    {
        $lock = Cache::lock('broadcast:'.$this->broadcastId, 90);
        if (! $lock->get()) {
            return;
        }

        try {
            $more = $this->send($meta, $data);
        } finally {
            $lock->release();
        }

        if ($more) {
            self::dispatch($this->broadcastId);
        }
    }

    /**
     * @return bool whether messages are left for another run
     */
    private function send(MetaClient $meta, AgentData $data): bool
    {
        $broadcast = Broadcast::query()->with('agent')->find($this->broadcastId);
        if ($broadcast === null || ! $broadcast->isRunning() || ! $broadcast->agent instanceof Agent) {
            return false;
        }

        $broadcast->update(['status' => Broadcast::SENDING, 'started_at' => $broadcast->started_at ?? now(), 'error' => null]);

        $parts = $broadcast->parts();
        $variables = $broadcast->variables;
        $deadline = microtime(true) + self::BUDGET;
        $memoryFailed = false;

        while (microtime(true) < $deadline) {
            $recipients = BroadcastRecipient::query()->with('lead')
                ->where('broadcast_id', $broadcast->id)->where('status', BroadcastRecipient::PENDING)
                ->orderBy('id')->limit(20)->get();

            if ($recipients->isEmpty()) {
                $broadcast->update(['status' => Broadcast::COMPLETED, 'finished_at' => now()]);

                return false;
            }

            if (Broadcast::query()->whereKey($broadcast->id)->value('status') !== Broadcast::SENDING) {
                return false; // canceled meanwhile
            }

            foreach ($recipients as $recipient) {
                $header = BroadcastVariables::resolve($variables['header'] ?? [], $recipient->lead, $recipient->name);
                $body = BroadcastVariables::resolve($variables['body'] ?? [], $recipient->lead, $recipient->name);

                try {
                    $wamid = $meta->sendTemplate(
                        $broadcast->agent, $broadcast->phone_number_id, $recipient->telefono,
                        $broadcast->template_name, $broadcast->template_language,
                        $parts->payload($header, $body, $variables['media_url'] ?? null),
                    );
                } catch (MetaException $e) {
                    if ($e->stopsBroadcast()) {
                        $broadcast->update(['status' => Broadcast::FAILED, 'error' => mb_substr($e->forUser(), 0, 250)]);

                        return false;
                    }

                    $recipient->update([
                        'status' => BroadcastRecipient::FAILED,
                        'error_code' => $e->metaCode ?: null,
                        'error' => mb_substr($e->forUser(), 0, 500),
                        'failed_at' => now(),
                    ]);

                    continue;
                }

                $recipient->update(['status' => BroadcastRecipient::SENT, 'wamid' => $wamid, 'sent_at' => now()]);

                // The agent's memory gets the message, so it has the context if the lead replies.
                if (! $memoryFailed) {
                    try {
                        $data->recordBroadcastMessage($broadcast->phone_number_id, $recipient->telefono, $parts->render($header, $body), $broadcast->id);
                    } catch (Throwable $e) {
                        $memoryFailed = true;
                        Log::warning('No se pudo guardar la difusión en la memoria del agente', ['broadcast' => $broadcast->id, 'error' => $e->getMessage()]);
                    }
                }
            }
        }

        return true;
    }
}
