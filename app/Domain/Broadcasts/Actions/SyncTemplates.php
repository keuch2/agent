<?php

namespace App\Domain\Broadcasts\Actions;

use App\Domain\Agents\Models\Agent;
use App\Domain\Broadcasts\Meta\MetaClient;
use App\Domain\Broadcasts\Meta\MetaException;
use App\Domain\Broadcasts\Models\WhatsappTemplate;

/**
 * Copies the templates of an agent's WhatsApp Business Account from Meta:
 * new ones, status changes (approved, rejected, paused) and deletions.
 */
final class SyncTemplates
{
    public function __construct(private readonly MetaClient $meta) {}

    /**
     * @throws MetaException
     */
    public function handle(Agent $agent): int
    {
        $remote = $this->meta->templates($agent);
        $seen = [];

        foreach ($remote as $template) {
            $name = (string) ($template['name'] ?? '');
            $language = (string) ($template['language'] ?? '');
            if ($name === '' || $language === '') {
                continue;
            }

            $reason = strtoupper((string) ($template['rejected_reason'] ?? 'NONE'));
            $row = WhatsappTemplate::query()->updateOrCreate(
                ['agent_id' => $agent->id, 'name' => $name, 'language' => $language],
                [
                    'meta_id' => (string) ($template['id'] ?? '') ?: null,
                    'category' => strtoupper((string) ($template['category'] ?? 'MARKETING')),
                    'status' => strtoupper((string) ($template['status'] ?? 'PENDING')),
                    'components' => array_values((array) ($template['components'] ?? [])),
                    'rejected_reason' => $reason === 'NONE' || $reason === '' ? null : $reason,
                    'synced_at' => now(),
                ],
            );
            $seen[] = $row->id;
        }

        WhatsappTemplate::query()->where('agent_id', $agent->id)->whereNotIn('id', $seen)->delete();

        return count($seen);
    }
}
