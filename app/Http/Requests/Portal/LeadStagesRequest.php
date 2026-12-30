<?php

namespace App\Http\Requests\Portal;

use App\Domain\Leads\Actions\ApplyAgentEvents;
use App\Domain\Leads\Enums\LeadStageKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The whole funnel of an agent, in order. The first stage is where new leads
 * enter, so it has to be an open one.
 */
class LeadStagesRequest extends FormRequest
{
    public const int MAX_STAGES = 12;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stages' => ['required', 'array', 'min:1', 'max:'.self::MAX_STAGES],
            'stages.*.id' => ['nullable', 'integer', 'distinct'],
            'stages.*.name' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'stages.*.kind' => ['required', Rule::enum(LeadStageKind::class)],
            'stages.*.trigger' => ['nullable', Rule::in(array_keys(ApplyAgentEvents::TRIGGER_LABELS)), 'distinct'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (($this->input('stages.0.kind')) !== LeadStageKind::Open->value) {
                $validator->errors()->add('stages', 'La primera etapa es donde entran los leads nuevos: tiene que ser una etapa en curso.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['stages' => 'etapas', 'stages.*.name' => 'nombre de la etapa', 'stages.*.kind' => 'tipo de etapa'];
    }
}
