<?php

namespace App\Http\Requests\Portal;

use App\Domain\Agents\Data\PhoneFormatter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A lead created by hand. Access to the agent is checked in LeadController.
 */
class LeadStoreRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['telefono' => PhoneFormatter::normalize((string) $this->input('telefono'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'agent_id' => ['required', 'integer'],
            'telefono' => ['required', 'string'],
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'tags' => ['array', 'max:30'],
            'tags.*' => ['string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['telefono.required' => 'Escribí el WhatsApp con código de país (por ejemplo 595981123456) o como celular de Paraguay (0981 123 456).'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['agent_id' => 'agente', 'telefono' => 'WhatsApp', 'name' => 'nombre', 'company' => 'empresa', 'tags' => 'etiquetas'];
    }
}
