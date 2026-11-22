<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\AgentAccess;
use App\Domain\Agents\AgentGrant;
use App\Domain\Agents\Data\PhoneFormatter;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Shared helpers for the client portal pages, which read the n8n database
 * limited to the agents the user was granted.
 */
abstract class PortalController extends Controller
{
    public function __construct(protected readonly AgentAccess $access) {}

    /**
     * Grants with the ability, optionally narrowed to the agent chosen in ?agent=.
     *
     * @return Collection<int, AgentGrant>
     */
    protected function grants(Request $request, AgentAbility $ability): Collection
    {
        /** @var User $user */
        $user = $request->user();
        $grants = $this->access->grantsWith($user, $ability);
        $agentId = $request->integer('agent');

        return $agentId > 0 ? $grants->only([$agentId]) : $grants;
    }

    /**
     * @param  Collection<int, AgentGrant>  $grants
     * @return list<string>
     */
    protected function phoneNumberIds(Collection $grants): array
    {
        return array_values($grants->flatMap(fn (AgentGrant $g) => $g->phoneNumberIds())->all());
    }

    /**
     * @param  Collection<int, AgentGrant>  $grants
     * @return array<string, AgentGrant>
     */
    protected function byPhoneNumberId(Collection $grants): array
    {
        $map = [];
        foreach ($grants as $grant) {
            foreach ($grant->phoneNumberIds() as $id) {
                $map[$id] = $grant;
            }
        }

        return $map;
    }

    /**
     * Agents for the filter selector.
     *
     * @param  Collection<int, AgentGrant>  $grants
     * @return list<array{id: int, name: string}>
     */
    protected function agentOptions(Collection $grants): array
    {
        return array_values($grants->map(fn (AgentGrant $g) => ['id' => $g->agent->id, 'name' => $g->agent->name])->all());
    }

    protected function timezone(Request $request): string
    {
        $tenant = $request->attributes->get('tenant');

        return $tenant instanceof Tenant ? $tenant->timezone : 'America/Asuncion';
    }

    protected function phone(string $telefono, ?AgentGrant $grant): string
    {
        return PhoneFormatter::format($telefono, $grant?->allows(AgentAbility::ViewFullPhone) ?? false);
    }

    /**
     * @param  list<mixed>  $items
     * @return LengthAwarePaginator<int, mixed>
     */
    protected function paginate(Request $request, array $items, int $total, int $perPage): LengthAwarePaginator
    {
        return new LengthAwarePaginator($items, $total, $perPage, max(1, $request->integer('page', 1)), [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
    }
}
