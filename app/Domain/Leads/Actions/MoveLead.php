<?php

namespace App\Domain\Leads\Actions;

use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Leads\Models\LeadStageChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Moves a lead to a stage and writes it down in the lead's history. Every
 * stage change goes through here.
 */
final class MoveLead
{
    /**
     * @param  User|null  $user  null when the agent moved it
     * @return bool false when the lead was already in that stage
     */
    public function handle(Lead $lead, LeadStage $to, ?User $user, ?string $note = null, ?CarbonInterface $at = null): bool
    {
        if ($lead->lead_stage_id === $to->id) {
            return false;
        }

        $from = $lead->lead_stage_id === null ? null : LeadStage::query()->whereKey($lead->lead_stage_id)->value('name');
        $lead->lead_stage_id = $to->id;
        $lead->save();
        $this->record($lead, $from, $to, $user, $note, $at);

        return true;
    }

    /**
     * Moves many leads to a stage, each with its history line. Only leads of
     * the stage's agent that are not there already; returns how many moved.
     *
     * @param  list<int>  $ids
     */
    public function many(array $ids, LeadStage $to, User $user): int
    {
        $names = LeadStage::query()->where('agent_id', $to->agent_id)->pluck('name', 'id');
        $at = CarbonImmutable::now()->utc();
        $moved = 0;

        foreach (array_chunk($ids, 500) as $chunk) {
            $leads = Lead::query()->whereKey($chunk)->where('agent_id', $to->agent_id)
                ->where(fn ($q) => $q->whereNull('lead_stage_id')->orWhere('lead_stage_id', '!=', $to->id))
                ->get(['id', 'tenant_id', 'lead_stage_id']);

            if ($leads->isEmpty()) {
                continue;
            }

            Lead::query()->whereKey($leads->modelKeys())->update(['lead_stage_id' => $to->id]);
            LeadStageChange::query()->insert($leads->map(fn (Lead $lead): array => [
                'tenant_id' => $lead->tenant_id,
                'lead_id' => $lead->id,
                'from_stage' => $lead->lead_stage_id === null ? null : ($names[$lead->lead_stage_id] ?? null),
                'to_stage' => $to->name,
                'to_kind' => $to->kind->value,
                'user_id' => $user->id,
                'author' => $user->name,
                'note' => null,
                'created_at' => $at,
            ])->all());
            $moved += $leads->count();
        }

        return $moved;
    }

    /**
     * Writes the history line of a change that was already saved.
     */
    public function record(Lead $lead, ?string $from, LeadStage $to, ?User $user, ?string $note = null, ?CarbonInterface $at = null): void
    {
        $change = new LeadStageChange([
            'lead_id' => $lead->id,
            'from_stage' => $from,
            'to_stage' => $to->name,
            'to_kind' => $to->kind->value,
            'user_id' => $user?->id,
            'author' => $user === null ? LeadStageChange::AGENT : $user->name,
            'note' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 500),
            // In UTC: a time read from n8n carries its own offset, and the query would drop it.
            'created_at' => CarbonImmutable::instance($at ?? now())->utc(),
        ]);
        $change->tenant_id = $lead->tenant_id;
        $change->save();
    }
}
