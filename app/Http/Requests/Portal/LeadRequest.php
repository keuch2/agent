<?php

namespace App\Http\Requests\Portal;

use App\Domain\Leads\Models\Lead;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The card of a lead. Access is checked in LeadController (AgentAccess);
 * stage and owner are validated against the lead's agent and tenant.
 */
class LeadRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Lead $lead */
        $lead = $this->route('lead');

        return [
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'company' => ['nullable', 'string', 'max:255'],
            'interest' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'next_follow_up_on' => ['nullable', 'date'],
            'lead_stage_id' => ['required', 'integer', Rule::exists('lead_stages', 'id')->where('agent_id', $lead->agent_id)],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $lead->tenant_id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'contact_phone' => 'teléfono de contacto',
            'company' => 'empresa',
            'interest' => 'servicio de interés',
            'notes' => 'notas',
            'next_follow_up_on' => 'próximo seguimiento',
            'lead_stage_id' => 'etapa',
            'owner_id' => 'responsable',
        ];
    }
}
