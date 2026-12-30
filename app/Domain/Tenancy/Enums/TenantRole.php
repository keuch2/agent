<?php

namespace App\Domain\Tenancy\Enums;

/**
 * Roles inside a tenant (spatie/laravel-permission with teams = tenant_id).
 * The platform superadmin is the `users.is_superadmin` flag, not a role.
 *
 *  - Admin: manages the tenant's users and sees every agent of the tenant
 *    with every data permission.
 *  - Seller and Viewer: see only the agents assigned to them, with the
 *    permissions set on each assignment (a seller usually edits leads and
 *    sees only their own).
 */
enum TenantRole: string
{
    case Admin = 'tenant_admin';
    case Seller = 'seller';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Seller => 'Vendedor',
            self::Viewer => 'Lector',
        };
    }

    /**
     * @return list<TenantPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => TenantPermission::cases(),
            self::Seller, self::Viewer => [],
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $r) => ['value' => $r->value, 'label' => $r->label()], self::cases());
    }
}
