<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentAssignment;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Acceptance');

function tenantUser(?Tenant $tenant = null, TenantRole $role = TenantRole::Admin): User
{
    return User::factory()
        ->for($tenant ?? Tenant::factory()->create())
        ->withRole($role)
        ->create();
}

function superadmin(bool $withTwoFactor = true): User
{
    $factory = User::factory()->superadmin();

    return ($withTwoFactor ? $factory->withTwoFactor() : $factory)->create();
}

/**
 * @template T
 *
 * @param  callable(): T  $callback
 * @return T
 */
function asTenant(Tenant $tenant, callable $callback): mixed
{
    return app(TenantContext::class)->run($tenant->id, $callback);
}

function auditLogFor(Tenant $tenant, string $action = 'test.event'): AuditLog
{
    return asTenant($tenant, fn () => AuditLog::query()->create(['action' => $action]));
}

/**
 * Agent of a tenant with one Meta phone number ID.
 */
function agentFor(Tenant $tenant, string $phoneNumberId, string $name = 'Agente Ventas'): Agent
{
    return Agent::factory()->for($tenant)->withNumber($phoneNumberId)->create(['name' => $name]);
}

/**
 * Viewer of a tenant with access to the given agents (all abilities unless overridden).
 *
 * @param  list<Agent>  $agents
 * @param  array<string, bool>  $abilities
 */
function viewerOf(Tenant $tenant, array $agents, array $abilities = []): User
{
    $user = tenantUser($tenant, TenantRole::Viewer);

    foreach ($agents as $agent) {
        (new AgentAssignment)->setConnection(TenantContext::ADMIN_CONNECTION)->forceFill([
            'tenant_id' => $tenant->id,
            'agent_id' => $agent->id,
            'user_id' => $user->id,
            'can_view_conversations' => true,
            'can_manage_leads' => true,
            'can_view_actions' => true,
            'can_view_stats' => true,
            'can_view_full_phone' => true,
            'can_export' => true,
            ...$abilities,
        ])->save();
    }

    return $user;
}

/**
 * A message in the n8n agent memory (as the Postgres Chat Memory node stores it).
 */
function n8nMessage(string $phoneNumberId, string $telefono, string $type, string $text, ?string $at = null): int
{
    return (int) DB::connection('agentes')->table('n8n_chat_histories')->insertGetId([
        'session_id' => "{$phoneNumberId}:{$telefono}",
        'message' => json_encode(['type' => $type, 'content' => $text, 'additional_kwargs' => [], 'response_metadata' => []]),
        'creado' => $at ?? now()->toIso8601String(),
    ]);
}

/**
 * @param  array<string, mixed>  $data
 */
function n8nEvent(string $phoneNumberId, string $telefono, string $type, array $data = [], ?string $at = null): void
{
    DB::connection('agentes')->table('eventos')->insert([
        'workflow_id' => 'AgenteTest',
        'phone_number_id' => $phoneNumberId,
        'telefono' => $telefono,
        'tipo' => $type,
        'datos' => json_encode($data),
        'creado' => $at ?? now()->toIso8601String(),
    ]);
}

function n8nContact(string $phoneNumberId, string $telefono, string $name): void
{
    DB::connection('agentes')->table('contactos')->insert([
        'phone_number_id' => $phoneNumberId,
        'telefono' => $telefono,
        'nombre' => $name,
    ]);
}

/**
 * AI usage of one n8n execution (table consumos), in credits.
 */
function n8nUsage(string $phoneNumberId, float $credits, string $at, ?int $executionId = null): void
{
    static $nextId = 1;

    DB::connection('agentes')->table('consumos')->insert([
        'execution_id' => $executionId ?? $nextId++,
        'workflow_id' => 'AgenteTest',
        'phone_number_id' => $phoneNumberId,
        'telefono' => '595991000001',
        'modelo' => 'claude-sonnet-5-5',
        'tokens_entrada' => 2500,
        'tokens_salida' => 300,
        'costo_usd' => $credits / 100,
        'creditos' => $credits,
        'creado' => $at,
    ]);
}

/**
 * Rows of cupos_credito, keyed by phone number ID.
 *
 * @return array<string, array{cupo: string, creditos_mes: int, zona: string}>
 */
function creditQuotaRows(): array
{
    return DB::connection('agentes')->table('cupos_credito')->orderBy('phone_number_id')->get()
        ->mapWithKeys(fn ($r) => [$r->phone_number_id => ['cupo' => $r->cupo, 'creditos_mes' => (int) $r->creditos_mes, 'zona' => $r->zona]])
        ->all();
}

/** What the n8n agent of a number gets from the modules of its tenant. */
function agentModules(string $phoneNumberId): mixed
{
    return json_decode(DB::connection('pgsql_owner')->scalar('SELECT modulos.consultar(?)', [$phoneNumberId]), true);
}
