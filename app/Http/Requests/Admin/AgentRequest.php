<?php

namespace App\Http\Requests\Admin;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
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
            'workflow_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('agents', 'workflow_id')->ignore($agentId)],
            'status' => ['required', Rule::enum(AgentStatus::class)],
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
