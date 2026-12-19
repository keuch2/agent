<?php

namespace App\Domain\Agents\Enums;

/**
 * What a user can see (and edit) of an agent; each case is a column of
 * agent_user. ManageLeads only matters together with ViewConversations;
 * ManageBroadcasts covers templates and broadcasts (it sends messages).
 */
enum AgentAbility: string
{
    case ViewConversations = 'can_view_conversations';
    case ManageLeads = 'can_manage_leads';
    case ManageBroadcasts = 'can_manage_broadcasts';
    case ViewActions = 'can_view_actions';
    case ViewStats = 'can_view_stats';
    case ViewFullPhone = 'can_view_full_phone';
    case Export = 'can_export';

    public function label(): string
    {
        return match ($this) {
            self::ViewConversations => 'Leads y conversaciones',
            self::ManageLeads => 'Editar leads',
            self::ManageBroadcasts => 'Difusiones de WhatsApp',
            self::ViewActions => 'Acciones',
            self::ViewStats => 'Estadísticas',
            self::ViewFullPhone => 'Teléfonos completos',
            self::Export => 'Exportar',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $a) => ['value' => $a->value, 'label' => $a->label()], self::cases());
    }
}
