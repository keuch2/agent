<?php

namespace App\Domain\Agents\Enums;

enum AgentStatus: string
{
    case Active = 'active';
    case Testing = 'testing';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Testing => 'En pruebas',
            self::Inactive => 'Dado de baja',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
