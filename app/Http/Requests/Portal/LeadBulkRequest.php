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
            'action' => ['required', Rule::in(['add_tag', 'remove_tag', 'delete'])],
            'tag' => ['required_unless:action,delete', 'nullable', 'string', 'max:40'],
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
        return ['tag' => 'etiqueta', 'ids' => 'leads'];
    }
}
