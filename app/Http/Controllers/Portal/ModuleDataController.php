<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Screens where a tenant loads what its modules need (catalogue, data to ask
 * for…). Only for the tenant's administrators, and only while Mister Co.
 * has the module turned on for the tenant.
 */
abstract class ModuleDataController extends Controller
{
    public function __construct(protected readonly ModuleStore $modules) {}

    protected function tenant(Request $request, string $module): Tenant
    {
        Gate::authorize('viewAny', User::class);

        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant && $this->modules->isEnabled($tenant, $module), 404);

        return $tenant;
    }
}
