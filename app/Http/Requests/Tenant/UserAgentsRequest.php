<?php

namespace App\Http\Requests\Tenant;

use App\Domain\Agents\Enums\AgentAbility;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Agents a viewer can see and what of each. Agent IDs are validated against
 * the active tenant's agents (the query runs under its scope and RLS).
 */
class UserAgentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User && $this->user()->can('update', $target);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'agents' => ['present', 'array'],
            'agents.*.agent_id' => ['required', 'integer', 'distinct', Rule::exists('agents', 'id')],
        ];

        $rules['agents.*.own_leads_only'] = ['sometimes', 'boolean'];

        foreach (AgentAbility::cases() as $ability) {
            $rules["agents.*.{$ability->value}"] = ['required', 'boolean'];
        }

        return $rules;
    }
}
