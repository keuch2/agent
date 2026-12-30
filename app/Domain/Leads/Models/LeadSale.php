<?php

namespace App\Domain\Leads\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A sale closed with a lead, with the amount the seller entered.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $lead_id
 * @property int $agent_id
 * @property int|null $user_id
 * @property string $amount
 * @property string $currency
 * @property string|null $note
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'lead_id', 'agent_id', 'user_id', 'amount', 'currency', 'note', 'created_at'])]
class LeadSale extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
