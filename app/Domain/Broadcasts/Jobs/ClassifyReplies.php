<?php

namespace App\Domain\Broadcasts\Jobs;

use App\Domain\Broadcasts\Models\Broadcast;
use App\Domain\Broadcasts\Models\BroadcastRecipient;
use App\Domain\Broadcasts\Support\SentimentClassifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Classifies the replies to a broadcast that have no sentiment yet, in
 * batches; queues itself again while replies are left.
 */
class ClassifyReplies implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 55;

    private const int BATCH = 40;

    public function __construct(public readonly int $broadcastId) {}

    public function handle(SentimentClassifier $classifier): void
    {
        $broadcast = Broadcast::query()->find($this->broadcastId);
        if ($broadcast === null || ! $classifier->isConfigured()) {
            return;
        }

        $pending = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id)
            ->whereNotNull('replied_at')->whereNull('sentiment')->where('reply', '!=', '')
            ->orderBy('id')->limit(self::BATCH + 1)->pluck('reply', 'id')->all();

        if ($pending === []) {
            return;
        }

        $more = count($pending) > self::BATCH;
        $batch = array_slice($pending, 0, self::BATCH, true);
        $variables = $broadcast->variables;
        /** @return list<string> */
        $example = fn (string $part): array => array_values(array_map(
            fn (array $v): string => $v['source'] === 'text' ? (string) $v['value'] : '…',
            (array) ($variables[$part] ?? []),
        ));

        $sentiments = $classifier->classify($broadcast->parts()->render($example('header'), $example('body')), $batch);

        foreach ($sentiments as $id => $sentiment) {
            BroadcastRecipient::query()->whereKey($id)->update(['sentiment' => $sentiment]);
        }

        // Stop instead of looping when Claude classified nothing of a full batch.
        if ($more && $sentiments !== []) {
            self::dispatch($this->broadcastId);
        }
    }
}
