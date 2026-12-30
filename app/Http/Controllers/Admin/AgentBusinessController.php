<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Models\Agent;
use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\ModuleStore;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * What an agent knows of its business when that lives in n8n's table instead
 * of in a workflow: everything for the shared agent, and the tenant's own
 * instructions for any agent with modules.
 */
class AgentBusinessController extends Controller
{
    /** Keys the shared agent reads (its "Datos del cliente"). */
    private const array SHARED_FIELDS = ['negocio', 'info_negocio', 'email_derivacion', 'whatsapp_derivacion'];

    public function edit(Agent $agent, ModuleStore $store): Response
    {
        try {
            $data = $store->businessData($agent->tenant, $agent->phoneNumberIds());
        } catch (Throwable $e) {
            Log::warning('No se pudieron leer los datos del negocio en n8n', ['error' => $e->getMessage()]);
            $data = null;
        }

        return Inertia::render('admin/agents/business', [
            'agent' => $agent->only(['id', 'name']),
            'shared' => $agent->workflow_id === ModuleStore::SHARED_WORKFLOW,
            'hasNumbers' => $agent->phoneNumberIds() !== [],
            'data' => $data === null ? null : array_map(strval(...), array_intersect_key($data, array_flip([...self::SHARED_FIELDS, 'instrucciones']))),
        ]);
    }

    public function update(Request $request, Agent $agent, ModuleStore $store, AuditLogger $audit): RedirectResponse
    {
        $shared = $agent->workflow_id === ModuleStore::SHARED_WORKFLOW;
        $input = $request->validate([
            'negocio' => [$shared ? 'required' : 'exclude', 'string', 'max:120'],
            'info_negocio' => [$shared ? 'required' : 'exclude', 'string', 'max:12000'],
            'email_derivacion' => [$shared ? 'required' : 'exclude', 'email', 'max:255'],
            'whatsapp_derivacion' => [$shared ? 'nullable' : 'exclude', 'string', 'max:20', 'regex:/^[0-9]*$/'],
            'instrucciones' => ['nullable', 'string', 'max:6000'],
        ], ['whatsapp_derivacion.regex' => 'El WhatsApp va solo con números, con el código de país.'], [
            'negocio' => 'nombre del negocio', 'info_negocio' => 'información del negocio',
            'email_derivacion' => 'email del equipo', 'whatsapp_derivacion' => 'WhatsApp del equipo',
        ]);

        $values = array_map(fn (?string $v): ?string => trim((string) $v) === '' ? null : trim((string) $v), $input + ['instrucciones' => null]);

        try {
            $store->saveBusinessData($agent->tenant, $agent->phoneNumberIds(), $values);
        } catch (Throwable $e) {
            Log::error('No se pudieron guardar los datos del negocio en n8n', ['error' => $e->getMessage()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => ModuleStore::FAILED_MESSAGE]);

            return back();
        }

        $audit->record('agent.business_updated', $agent, new: ['campos' => array_keys(array_filter($values))], tenantId: $agent->tenant_id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos guardados. Rigen desde el próximo mensaje.']);

        return back();
    }
}
