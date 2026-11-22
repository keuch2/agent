<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessHours;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Summary of the agents' activity for the chosen period, compared with the
 * previous period of the same length.
 */
class DashboardController extends PortalController
{
    public const array PERIODS = [7, 30, 90];

    public function __invoke(Request $request, AgentData $data): Response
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
        ]);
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
