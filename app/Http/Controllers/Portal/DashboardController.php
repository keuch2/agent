<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\AgentGrant;
use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Domain\Agents\Support\CreditQuota;
use App\Domain\Modules\ModuleStore;
use App\Domain\Modules\SalesBoard;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessHours;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Summary of the agents' activity for the chosen period, compared with the
 * previous period of the same length.
 */
class DashboardController extends PortalController
{
    public const array PERIODS = [7, 30, 90];

    public function __invoke(Request $request, AgentData $data, SalesBoard $board): Response
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        $all = $this->access->grantsWith($user, AgentAbility::ViewStats);
        $days = in_array($request->integer('days'), self::PERIODS, true) ? $request->integer('days') : 30;

        if ($all->isEmpty()) {
            return Inertia::render('dashboard', [
                'hasStats' => false,
                'hasAgents' => $this->access->grants($user)->isNotEmpty(),
                'days' => $days,
                'credits' => $this->credits($data, $tenant, $user),
            ]);
        }

        $timezone = $tenant->timezone;
        $hours = BusinessHours::forTenant($tenant);
        $to = CarbonImmutable::now($timezone);
        $from = $to->startOfDay()->subDays($days - 1);
        $phoneNumberIds = $this->phoneNumberIds($this->grants($request, AgentAbility::ViewStats));

        $current = $data->stats($phoneNumberIds, $from, $to, $timezone, $hours);
        $previous = $data->stats($phoneNumberIds, $from->subDays($days), $from, $timezone, $hours)['totals'];

        return Inertia::render('dashboard', [
            'hasStats' => true,
            'hasAgents' => true,
            'days' => $days,
            'periods' => self::PERIODS,
            'agents' => $this->agentOptions($all),
            'filters' => ['agent' => $request->integer('agent') ?: null],
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => $current['totals'],
            'previous' => $previous,
            'daily' => $this->fillDays($current['daily'], $from, $days),
            'heatmap' => $current['heatmap'],
            'businessHours' => $hours->toArray(),
            'credits' => $this->credits($data, $tenant, $user),
            'board' => $this->board($board, $tenant, $this->grants($request, AgentAbility::ViewStats), $from, $to),
            'currency' => app(ModuleStore::class)->currency($tenant),
        ]);
    }

    /**
     * Sales board; null without the module or if n8n cannot be read.
     *
     * @param  Collection<int, AgentGrant>  $grants
     * @return array<string, mixed>|null
     */
    private function board(SalesBoard $board, Tenant $tenant, Collection $grants, CarbonImmutable $from, CarbonImmutable $to): ?array
    {
        try {
            return $board->build($tenant, $grants, $from, $to);
        } catch (Throwable $e) {
            Log::warning('No se pudo armar el tablero de ventas', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * AI credits of the current month. The quota is company-wide, so the
     * total counts every phone number of the tenant; the breakdown lists only
     * the agents the user can access. Independent of the period selector.
     *
     * @return array{limit: int|null, used: float, available: float|null, percent: float|null, level: string, period_start: string, renews_on: string, agents: list<array{id: int, name: string, used: float}>}
     */
    private function credits(AgentData $data, Tenant $tenant, User $user): array
    {
        [$from, $to] = CreditQuota::currentPeriod($tenant->timezone);
        $limit = CreditQuota::monthlyLimit($tenant);

        $tenantIds = AgentPhoneNumber::query()->where('tenant_id', $tenant->id)->pluck('phone_number_id')->all();
        $byNumber = $data->creditsUsed(array_values($tenantIds), $from, $to);
        $used = round(array_sum($byNumber), 1);
        $percent = $limit === null ? null : ($limit === 0 ? 100.0 : round(min(100, $used / $limit * 100), 1));

        return [
            'limit' => $limit,
            'used' => $used,
            'available' => $limit === null ? null : round(max(0, $limit - $used), 1),
            'percent' => $percent,
            'level' => match (true) {
                $limit === null => 'unlimited',
                $used >= $limit => 'exhausted',
                $used >= $limit * CreditQuota::WARNING_RATIO => 'warning',
                default => 'ok',
            },
            'period_start' => $from->toDateString(),
            'renews_on' => $to->toDateString(),
            'agents' => array_values($this->access->grants($user)->map(fn (AgentGrant $g): array => [
                'id' => $g->agent->id,
                'name' => $g->agent->name,
                'used' => round(array_sum(array_intersect_key($byNumber, array_flip($g->phoneNumberIds()))), 1),
            ])->all()),
        ];
    }

    /**
     * @param  list<array{date: string, conversations: int, received: int, handovers: int}>  $daily
     * @return list<array{date: string, conversations: int, received: int, handovers: int}>
     */
    private function fillDays(array $daily, CarbonImmutable $from, int $days): array
    {
        $byDate = array_column($daily, null, 'date');
        $filled = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $from->addDays($i)->toDateString();
            $filled[] = $byDate[$date] ?? ['date' => $date, 'conversations' => 0, 'received' => 0, 'handovers' => 0];
        }

        return $filled;
    }
}
