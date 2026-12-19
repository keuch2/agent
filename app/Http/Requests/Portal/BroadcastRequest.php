<?php

namespace App\Http\Requests\Portal;

use App\Domain\Broadcasts\Support\BroadcastVariables;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A broadcast to send. The agent, template, number and tags are checked
 * against what the user may use in BroadcastController.
 */
class BroadcastRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $variable = fn (string $key): array => [
            $key => ['array', 'max:20'],
            $key.'.*.source' => ['required', Rule::in(array_keys(BroadcastVariables::SOURCES))],
            $key.'.*.value' => ['required', 'string', 'max:200', 'not_regex:/[\n\t]| {5,}/'],
        ];

        return [
            'agent_id' => ['required', 'integer'],
            'template_id' => ['required', 'integer'],
            'phone_number_id' => ['required', 'string'],
            'name' => ['required', 'string', 'max:120'],
            'tags' => ['array', 'max:50'],
            'tags.*' => ['integer'],
            'match' => [Rule::in(['any', 'all'])],
            'exclude' => ['array', 'max:50'],
            'exclude.*' => ['integer'],
            ...$variable('header_variables'),
            ...$variable('body_variables'),
            'media_url' => ['nullable', 'url:https', 'max:2000'],
            'expected' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.*.value.required' => 'Completá el texto (o el texto de reemplazo para los leads que no tengan ese dato).',
            '*.*.value.not_regex' => 'El texto de una variable no admite saltos de línea ni tabulaciones.',
            'expected.min' => 'No hay leads que cumplan con esa selección.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['agent_id' => 'agente', 'template_id' => 'plantilla', 'phone_number_id' => 'número', 'name' => 'nombre', 'media_url' => 'enlace del archivo'];
    }
}
