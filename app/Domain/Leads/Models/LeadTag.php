<?php

namespace App\Domain\Leads\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A label the team puts on leads to classify them (and to choose who gets a
 * broadcast). Tags belong to the tenant, not to one agent.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 */
#[Fillable(['name'])]
class LeadTag extends Model
{
    use BelongsToTenant;

    /**
     * @return BelongsToMany<Lead, $this>
     */
    public function leads(): BelongsToMany
    {
        return $this->belongsToMany(Lead::class, 'lead_lead_tag');
    }

    /**
     * Tags by name, creating the missing ones (case-insensitive match).
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    public static function idsFor(array $names): array
    {
        $ids = [];

        foreach ($names as $name) {
            $name = mb_substr(trim(preg_replace('/\s+/', ' ', $name) ?? ''), 0, 40);
            if ($name === '') {
                continue;
            }

            $tag = self::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
                ?? self::query()->create(['name' => $name]);
            $ids[$tag->id] = $tag->id;
        }

        return array_values($ids);
    }
}
