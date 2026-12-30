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
