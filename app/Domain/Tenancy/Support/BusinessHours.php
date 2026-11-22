<?php

namespace App\Domain\Tenancy\Support;

use App\Domain\Tenancy\Models\Tenant;

/**
 * The tenant team's opening hours (tenants.settings.business_hours), used to
 * count the messages that arrive outside them.
 */
final readonly class BusinessHours
{
    public const array DEFAULT = ['days' => [1, 2, 3, 4, 5], 'start' => '09:00', 'end' => '18:00'];

    /**
     * @param  list<int>  $days  ISO weekdays, 1 = Monday … 7 = Sunday
     */
    public function __construct(
        public array $days,
        public string $start,
        public string $end,
    ) {}

    public static function forTenant(Tenant $tenant): self
    {
        $settings = $tenant->settings['business_hours'] ?? [];
        $value = array_merge(self::DEFAULT, is_array($settings) ? $settings : []);

        return new self(
            array_values(array_map('intval', (array) $value['days'])),
            (string) $value['start'],
            (string) $value['end'],
        );
    }

    /**
     * @return array{days: list<int>, start: string, end: string}
     */
    public function toArray(): array
    {
        return ['days' => $this->days, 'start' => $this->start, 'end' => $this->end];
    }
}
