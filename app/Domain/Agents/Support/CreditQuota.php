<?php

namespace App\Domain\Agents\Support;

use App\Domain\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

/**
 * Monthly AI credit quota of a tenant (tenants.settings.ai_credits_monthly).
 * One credit is US$0.01 of real Claude API cost; n8n computes the credits of
 * each execution (table `consumos` in the agentes database). The quota renews
 * on the first day of each month in the tenant's timezone. Null = no limit.
 */
final class CreditQuota
{
    public const string SETTING = 'ai_credits_monthly';

    /** Share of the quota from which the dashboard warns. */
    public const float WARNING_RATIO = 0.8;

    public static function monthlyLimit(Tenant $tenant): ?int
    {
        $value = $tenant->settings[self::SETTING] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} [start of this month, start of next month] in the timezone
     */
    public static function currentPeriod(string $timezone): array
    {
        $start = CarbonImmutable::now($timezone)->startOfMonth();

        return [$start, $start->addMonth()];
    }
}
