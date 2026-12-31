<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An action on many leads: the ticked ones (`ids`) or every lead of the
 * list's filters (`all`). Access is checked in LeadController.
 */
class LeadBulkRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['add_tag', 'remove_tag', 'move_stage', 'delete'])],
            'tag' => ['required_if:action,add_tag,remove_tag', 'nullable', 'string', 'max:40'],
            'stage' => ['required_if:action,move_stage', 'nullable', 'integer'],
            'all' => ['boolean'],
            'ids' => ['required_unless:all,true', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'filters' => ['array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tag' => 'etiqueta', 'stage' => 'etapa', 'ids' => 'leads'];
    }
}
