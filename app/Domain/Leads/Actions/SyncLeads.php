<?php

namespace App\Domain\Leads\Actions;

use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Data\PhoneFormatter;
use App\Domain\Agents\Models\Agent;
use App\Domain\Leads\Models\Lead;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns every contact of the agents into a lead and refreshes what comes from
 * n8n (profile name, first and last message, count, handover). New leads
 * enter the agent's first stage with the profile name as their name and the
 * WhatsApp number as their contact phone. A profile name that arrives later
 * becomes the name of a lead that had none. What the team filled in is never
 * touched. A lead the team deleted comes back when the contact has a message
 * newer than the deletion.
 *
 * It runs before the leads are listed or opened, so it needs no scheduler:
 * the n8n memory is the source of truth and this only copies a summary.
 * Contacts of an agent's numbers are merged into one lead per contact.
 */
final class SyncLeads
{
    private const int CHUNK = 500;

    /** Minutes read again on every sync, so a message written meanwhile is not missed. */
    private const int OVERLAP_MINUTES = 2;

    public function __construct(
        private readonly AgentData $data,
        private readonly EnsureLeadStages $stages,
        private readonly ApplyAgentEvents $events,
    ) {}

    /**
     * @param  Collection<int, Agent>  $agents  agents of the active tenant
     */
    public function handle(Collection $agents): void
    {
        $agentByNumber = [];
        foreach ($agents as $agent) {
            foreach ($agent->phoneNumberIds() as $pid) {
                $agentByNumber[$pid] = $agent;
            }
        }

        if ($agentByNumber === []) {
            return;
        }

        // Only what changed since the last time: n8n's clock when these agents were last read, a little
        // earlier in case a message was still being written. An agent never read brings everything.
        $now = $this->data->now();
        $synced = $agents->map(fn (Agent $a) => $a->leads_synced_at);
        $since = $synced->contains(null) ? null : $synced->min()?->subMinutes(self::OVERLAP_MINUTES);

        $contacts = [];
        foreach ($this->data->contactSummaries(array_map(strval(...), array_keys($agentByNumber)), $since) as $row) {
            $agent = $agentByNumber[$row['pid']];
            $key = $agent->id.':'.$row['telefono'];
            $current = $contacts[$key] ?? null;

            $contacts[$key] = $current === null ? [
                'tenant_id' => $agent->tenant_id,
                'agent_id' => $agent->id,
                'telefono' => $row['telefono'],
                'profile_name' => $row['nombre'],
                'conversation_id' => $row['id'],
                'first_message_at' => $row['primero'],
                'last_message_at' => $row['ultimo'],
                'message_count' => $row['mensajes'],
                'handed_over' => $row['derivada'],
            ] : [
                ...$current,
                'profile_name' => $current['profile_name'] ?? $row['nombre'],
                'conversation_id' => min($current['conversation_id'], $row['id']),
                'first_message_at' => $this->earliest($current['first_message_at'], $row['primero']),
                'last_message_at' => $this->latest($current['last_message_at'], $row['ultimo']),
                'message_count' => $current['message_count'] + $row['mensajes'],
                'handed_over' => $current['handed_over'] || $row['derivada'],
            ];
        }

        if ($contacts !== []) {
            $withContacts = $agents->filter(fn (Agent $a) => in_array($a->id, array_column($contacts, 'agent_id'), true))->values();
            $entry = $this->stages->handle($withContacts);

            foreach (array_chunk(array_values($contacts), self::CHUNK) as $chunk) {
                $this->upsert($chunk, $entry);
            }
        }

        Agent::query()->whereKey($agents->map(fn (Agent $a) => $a->id)->all())->update(['leads_synced_at' => $now]);
        $agents->each(fn (Agent $a) => $a->setAttribute('leads_synced_at', $now)->syncOriginalAttribute('leads_synced_at'));

        $this->events->handle($agents->filter(fn (Agent $a) => $a->phoneNumberIds() !== [])->values());
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, int>  $entry
     */
    private function upsert(array $rows, array $entry): void
    {
        $values = [];
        $bindings = [];
        $now = now()->toIso8601String();

        foreach ($rows as $row) {
            $values[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            array_push(
                $bindings,
                $row['tenant_id'], $row['agent_id'], $row['telefono'], $entry[$row['agent_id']] ?? null,
                $row['profile_name'], PhoneFormatter::contactPhone($row['telefono']), $row['profile_name'], $row['conversation_id'],
                $row['first_message_at'], $row['last_message_at'], $row['message_count'],
                $row['handed_over'] ? 'true' : 'false', $now, $now,
            );
        }

        // Only rows that changed are written, so listing leads stays cheap.
        DB::connection((new Lead)->getConnectionName())->statement('
            INSERT INTO leads (tenant_id, agent_id, telefono, lead_stage_id, name, contact_phone, profile_name, conversation_id,
                               first_message_at, last_message_at, message_count, handed_over, created_at, updated_at)
            VALUES '.implode(', ', $values).'
            ON CONFLICT (agent_id, telefono) DO UPDATE
               SET name = CASE WHEN leads.name IS NULL AND leads.profile_name IS NULL THEN EXCLUDED.profile_name ELSE leads.name END,
                   profile_name = COALESCE(EXCLUDED.profile_name, leads.profile_name),
                   conversation_id = EXCLUDED.conversation_id,
                   first_message_at = EXCLUDED.first_message_at,
                   last_message_at = EXCLUDED.last_message_at,
                   message_count = EXCLUDED.message_count,
                   handed_over = EXCLUDED.handed_over,
                   deleted_at = CASE WHEN EXCLUDED.last_message_at > leads.deleted_at THEN NULL ELSE leads.deleted_at END
             WHERE (leads.profile_name, leads.conversation_id, leads.first_message_at, leads.last_message_at, leads.message_count, leads.handed_over)
                   IS DISTINCT FROM
                   (COALESCE(EXCLUDED.profile_name, leads.profile_name), EXCLUDED.conversation_id, EXCLUDED.first_message_at,
                    EXCLUDED.last_message_at, EXCLUDED.message_count, EXCLUDED.handed_over)
        ', $bindings);
    }

    private function earliest(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return strtotime($a) <= strtotime($b) ? $a : $b;
    }

    private function latest(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return strtotime($a) >= strtotime($b) ? $a : $b;
    }
}
