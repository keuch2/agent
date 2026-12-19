<?php

namespace App\Domain\Broadcasts\Actions;

use App\Domain\Agents\Models\Agent;
use App\Domain\Broadcasts\Jobs\SendBroadcast;
use App\Domain\Broadcasts\Models\Broadcast;
use App\Domain\Broadcasts\Models\BroadcastRecipient;
use App\Domain\Broadcasts\Models\WhatsappTemplate;
use App\Domain\Leads\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a broadcast with its recipients (a snapshot of the segment at this
 * moment) and queues the sending.
 */
final class StartBroadcast
{
    public function __construct(private readonly BroadcastAudience $audience) {}

    /**
     * @param  array{tags?: list<int>, match?: string, exclude?: list<int>}  $segment
     * @param  array{header: list<array{source: string, value: string}>, body: list<array{source: string, value: string}>, media_url: string|null}  $variables
     */
    public function handle(User $user, Agent $agent, WhatsappTemplate $template, string $phoneNumberId, string $name, array $segment, array $variables): Broadcast
    {
        $broadcast = DB::connection((new Broadcast)->getConnectionName())->transaction(function () use ($user, $agent, $template, $phoneNumberId, $name, $segment, $variables): Broadcast {
            $broadcast = Broadcast::query()->create([
                'agent_id' => $agent->id,
                'whatsapp_template_id' => $template->id,
                'name' => $name,
                'phone_number_id' => $phoneNumberId,
                'template_name' => $template->name,
                'template_language' => $template->language,
                'template_components' => $template->components,
                'segment' => ['tags' => $segment['tags'] ?? [], 'match' => $segment['match'] ?? 'any', 'exclude' => $segment['exclude'] ?? []],
                'variables' => $variables,
                'status' => Broadcast::QUEUED,
                'created_by' => $user->id,
            ]);

            $now = now();
            $total = 0;

            $this->audience->query($agent, $segment)->select(['id', 'telefono', 'name', 'profile_name'])
                ->chunkById(1000, function ($leads) use ($broadcast, $now, &$total): void {
                    BroadcastRecipient::query()->insert($leads->map(fn (Lead $lead) => [
                        'tenant_id' => $broadcast->tenant_id,
                        'broadcast_id' => $broadcast->id,
                        'lead_id' => $lead->id,
                        'telefono' => $lead->telefono,
                        'name' => $lead->displayName(),
                        'status' => BroadcastRecipient::PENDING,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all());
                    $total += $leads->count();
                });

            $broadcast->update(['total' => $total]);

            return $broadcast;
        });

        SendBroadcast::dispatch($broadcast->id);

        return $broadcast;
    }
}
