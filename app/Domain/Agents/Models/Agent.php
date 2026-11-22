<?php

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\AgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A WhatsApp agent that runs in n8n (one workflow), registered here to assign
 * it to a tenant. Its data is found in the n8n database by phone number ID.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $workflow_id
 * @property AgentStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['tenant_id', 'name', 'workflow_id', 'status'])]
#[UseFactory(AgentFactory::class)]
class Agent extends Model
{
    /** @use HasFactory<AgentFactory> */
    use BelongsToTenant, HasFactory;

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['status' => AgentStatus::class];
    }

    /**
     * @return HasMany<AgentPhoneNumber, $this>
     */
    public function phoneNumbers(): HasMany
    {
        return $this->hasMany(AgentPhoneNumber::class);
    }

    /**
     * @return BelongsToMany<User, $this, AgentAssignment, 'assignment'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(AgentAssignment::class)
            ->as('assignment')
            ->withPivot(AgentAssignment::PERMISSIONS)
            ->withTimestamps();
    }

    /**
     * @return list<string>
     */
    public function phoneNumberIds(): array
    {
        return array_values($this->phoneNumbers->map(fn (AgentPhoneNumber $n): string => $n->phone_number_id)->all());
    }
}
