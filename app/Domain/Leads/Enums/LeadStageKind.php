<?php

namespace App\Domain\Leads\Enums;

/**
 * Whether a funnel stage is still in progress or closes the lead.
 */
enum LeadStageKind: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'En curso',
            self::Won => 'Ganado',
            self::Lost => 'Perdido',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $k) => ['value' => $k->value, 'label' => $k->label()], self::cases());
    }
}
