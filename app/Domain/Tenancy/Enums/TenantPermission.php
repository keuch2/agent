<?php

namespace App\Domain\Tenancy\Enums;

/**
 * Tenant-wide permissions. What each user sees of each agent (conversations,
 * actions, statistics, full phone numbers, export) is set per agent in
 * `agent_user`, see App\Domain\Agents\AgentAccess.
 */
enum TenantPermission: string
{
    case ManageUsers = 'users.manage';
}
