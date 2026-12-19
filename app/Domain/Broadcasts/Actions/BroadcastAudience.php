<?php

namespace App\Domain\Broadcasts\Actions;

use App\Domain\Agents\Models\Agent;
use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who receives a broadcast: the agent's WhatsApp leads (Facebook and
 * Instagram contacts cannot get a template), all of them or those with the
 * chosen tags, minus the excluded tags.
 */
final class BroadcastAudience
{
    /**
     * @param  array{tags?: list<int>, match?: string, exclude?: list<int>}  $segment
     * @return Builder<Lead>
     */
    public function query(Agent $agent, array $segment): Builder
    {
        $tags = array_values(array_unique($segment['tags'] ?? []));
        $exclude = array_values(array_unique($segment['exclude'] ?? []));

        $query = Lead::query()->where('agent_id', $agent->id)->whereRaw("telefono ~ '^[0-9]{8,15}$'");

        if ($tags !== [] && ($segment['match'] ?? 'any') === 'all') {
            foreach ($tags as $tag) {
                $query->whereHas('tags', fn (Builder $t) => $t->whereKey($tag));
            }
        } elseif ($tags !== []) {
            $query->whereHas('tags', fn (Builder $t) => $t->whereKey($tags));
        }

        if ($exclude !== []) {
            $query->whereDoesntHave('tags', fn (Builder $t) => $t->whereKey($exclude));
        }

        return $query;
    }
}
