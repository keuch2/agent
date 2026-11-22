<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\AuditLogger;
use App\Domain\Tenancy\Actions\CreateTenant;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessHours;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TenantRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Tenant::class);

        $tenants = Tenant::query()
            ->withCount('users')
            ->latest()
            ->paginate(25)
            ->through(fn (Tenant $tenant) => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'ruc' => $tenant->ruc,
                'status' => $tenant->status->value,
                'status_label' => $tenant->status->label(),
                'users_count' => $tenant->users_count,
                'created_at' => $tenant->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/tenants/index', ['tenants' => $tenants]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Tenant::class);

        return Inertia::render('admin/tenants/form', $this->formOptions());
    }

    public function store(TenantRequest $request, CreateTenant $createTenant): RedirectResponse
    {
        $tenant = $createTenant->handle(
            $request->safe()->only(['name', 'legal_name', 'ruc', 'timezone'])
                + ['settings' => ['business_hours' => $this->businessHours($request)]],
            ['name' => $request->validated('admin_name'), 'email' => $request->validated('admin_email')],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Empresa creada. Enviamos el acceso a {$request->validated('admin_email')}."]);

        return to_route('admin.tenants.edit', $tenant);
    }

    public function edit(Tenant $tenant): Response
    {
        Gate::authorize('update', $tenant);

        return Inertia::render('admin/tenants/form', [
            ...$this->formOptions(),
            'tenant' => $tenant->only(['id', 'name', 'legal_name', 'ruc', 'timezone']) + [
                'status' => $tenant->status->value,
                'business_hours' => BusinessHours::forTenant($tenant)->toArray(),
            ],
        ]);
    }

    public function update(TenantRequest $request, Tenant $tenant, AuditLogger $audit): RedirectResponse
    {
        $tenant->fill($request->safe()->except('business_hours'));
        $hours = $this->businessHours($request);

        // jsonb reorders keys: only touch settings when the hours really change.
        if ($hours != BusinessHours::forTenant($tenant)->toArray()) {
            $tenant->settings = ['business_hours' => $hours] + $tenant->settings;
        }

        if ($tenant->isDirty('status') && $tenant->status === TenantStatus::Active) {
            $tenant->activated_at ??= now();
        }

        $tenant->save();
        $audit->recordChanges('tenant.updated', $tenant, tenantId: $tenant->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empresa actualizada.']);

        return back();
    }

    /**
     * @return array{days: list<int>, start: string, end: string}
     */
    private function businessHours(TenantRequest $request): array
    {
        $days = array_map('intval', (array) $request->validated('business_hours.days'));
        sort($days);

        return ['days' => $days, 'start' => $request->validated('business_hours.start'), 'end' => $request->validated('business_hours.end')];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'defaultBusinessHours' => BusinessHours::DEFAULT,
            'statuses' => TenantStatus::options(),
            'timezones' => timezone_identifiers_list(),
        ];
    }
}
