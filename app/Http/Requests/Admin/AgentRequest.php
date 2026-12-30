<?php

namespace App\Http\Requests\Admin;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Modules\ModuleStore;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Register an n8n agent and assign it to a tenant (superadmin panel).
 */
class AgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->is_superadmin;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'workflow_id' => trim((string) $this->input('workflow_id')),
            'waba_id' => trim((string) $this->input('waba_id')) ?: null,
            'meta_token' => trim((string) $this->input('meta_token')) ?: null,
            'phone_numbers' => array_values(array_filter(
                array_map(fn ($n) => [
                    'phone_number_id' => preg_replace('/\D/', '', (string) ($n['phone_number_id'] ?? '')),
                    'display_phone' => trim((string) ($n['display_phone'] ?? '')) ?: null,
                ], (array) $this->input('phone_numbers', [])),
                fn ($n) => $n['phone_number_id'] !== '',
            )),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $agent = $this->route('agent');
        $agentId = $agent instanceof Agent ? $agent->id : null;

        return [
            'tenant_id' => ['required', 'integer', Rule::exists('tenants', 'id')->withoutTrashed()],
            'name' => ['required', 'string', 'max:120'],
            'workflow_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('agents', 'workflow_id')->ignore($agentId)->whereNot('workflow_id', ModuleStore::SHARED_WORKFLOW)],
            'status' => ['required', Rule::enum(AgentStatus::class)],
            'waba_id' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+$/'],
            'meta_token' => ['nullable', 'string', 'max:2000'],
            'phone_numbers' => ['present', 'array', 'max:10'],
            'phone_numbers.*.phone_number_id' => ['required', 'string', 'max:32', 'distinct', Rule::unique('agent_phone_numbers', 'phone_number_id')->where(fn ($q) => $agentId === null ? $q : $q->where('agent_id', '!=', $agentId))],
            'phone_numbers.*.display_phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tenant_id' => 'empresa',
            'name' => 'nombre',
            'workflow_id' => 'ID del workflow',
            'status' => 'estado',
            'waba_id' => 'WABA ID',
            'meta_token' => 'token de Meta',
            'phone_numbers.*.phone_number_id' => 'Phone Number ID',
            'phone_numbers.*.display_phone' => 'número visible',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'workflow_id.regex' => 'El ID del workflow solo admite letras, números, guiones y guiones bajos.',
            'phone_numbers.*.phone_number_id.unique' => 'Ese Phone Number ID ya está asignado a otro agente.',
        ];
    }
}
