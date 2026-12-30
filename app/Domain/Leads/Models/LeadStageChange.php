<?php

namespace App\Domain\Leads\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One move of a lead between funnel stages: when, who (a user or the agent)
 * and why. Stage names are copied, so the history survives a renamed funnel.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $lead_id
 * @property string|null $from_stage
 * @property string $to_stage
 * @property string $to_kind
 * @property int|null $user_id
 * @property string $author
 * @property string|null $note
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'lead_id', 'from_stage', 'to_stage', 'to_kind', 'user_id', 'author', 'note', 'created_at'])]
class LeadStageChange extends Model
{
    use BelongsToTenant;

    public const string AGENT = 'Agente';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
