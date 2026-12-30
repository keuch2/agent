<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Actions\SyncCreditQuota;
use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Domain\Agents\Support\CreditQuota;
use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Actions\CreateTenant;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessHours;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TenantRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TenantController extends Controller
{
    public function index(AgentData $data): Response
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
                'credits' => ['limit' => CreditQuota::monthlyLimit($tenant), 'used' => $this->creditsUsed($data, $tenant)],
                'created_at' => $tenant->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/tenants/index', ['tenants' => $tenants]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Tenant::class);

        return Inertia::render('admin/tenants/form', $this->formOptions());
    }

    public function store(TenantRequest $request, CreateTenant $createTenant, SyncCreditQuota $syncQuota): RedirectResponse
    {
        $tenant = $createTenant->handle(
            $request->safe()->only(['name', 'legal_name', 'ruc', 'timezone'])
                + ['settings' => ['business_hours' => $this->businessHours($request), CreditQuota::SETTING => $this->creditLimit($request)]],
            ['name' => $request->validated('admin_name'), 'email' => $request->validated('admin_email')],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Empresa creada. Enviamos el acceso a {$request->validated('admin_email')}."]);
        $this->syncQuota($syncQuota, $tenant);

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
                CreditQuota::SETTING => CreditQuota::monthlyLimit($tenant),
            ],
        ]);
    }

    public function update(TenantRequest $request, Tenant $tenant, AuditLogger $audit, SyncCreditQuota $syncQuota, ModuleStore $modules): RedirectResponse
    {
        $tenant->fill($request->safe()->except(['business_hours', CreditQuota::SETTING]));
        $hours = $this->businessHours($request);
        $limit = $this->creditLimit($request);

        // jsonb reorders keys: only touch settings when a value really changes.
        if ($hours != BusinessHours::forTenant($tenant)->toArray()) {
            $tenant->settings = ['business_hours' => $hours] + $tenant->settings;
        }

        $quotaChanged = $limit !== CreditQuota::monthlyLimit($tenant) || $tenant->isDirty('timezone');

        if ($limit !== CreditQuota::monthlyLimit($tenant)) {
            $tenant->settings = [CreditQuota::SETTING => $limit] + $tenant->settings;
        }

        if ($tenant->isDirty('status') && $tenant->status === TenantStatus::Active) {
            $tenant->activated_at ??= now();
        }

        $tenant->save();
        $audit->recordChanges('tenant.updated', $tenant, tenantId: $tenant->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Empresa actualizada.']);

        if ($quotaChanged) {
            $this->syncQuota($syncQuota, $tenant);
        }

        if ($tenant->wasChanged(['name', 'timezone']) && ! $modules->trySync($tenant)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => ModuleStore::FAILED_MESSAGE]);
        }

        return back();
    }

    private function creditLimit(TenantRequest $request): ?int
    {
        $value = $request->validated(CreditQuota::SETTING);

        return $value === null ? null : (int) $value;
    }

    private function syncQuota(SyncCreditQuota $syncQuota, Tenant $tenant): void
    {
        if (! $syncQuota->trySync($tenant)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => SyncCreditQuota::FAILED_MESSAGE]);
        }
    }

    /**
     * Credits consumed this month, null when the n8n database is unreachable.
     */
    private function creditsUsed(AgentData $data, Tenant $tenant): ?float
    {
        $phoneNumberIds = AgentPhoneNumber::on(TenantContext::ADMIN_CONNECTION)->where('tenant_id', $tenant->id)->pluck('phone_number_id')->all();
        [$from, $to] = CreditQuota::currentPeriod($tenant->timezone);

        try {
            return round(array_sum($data->creditsUsed(array_values($phoneNumberIds), $from, $to)), 1);
        } catch (Throwable $e) {
            Log::warning('No se pudo leer el consumo de créditos de n8n', ['error' => $e->getMessage()]);

            return null;
        }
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
