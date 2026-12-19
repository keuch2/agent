<?php

namespace App\Http\Requests\Portal;

use App\Domain\Broadcasts\Support\TemplateComponents;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A WhatsApp template to submit to Meta, with Meta's own limits so most
 * rejections show up before sending it. Access is checked in the controller.
 */
class TemplateRequest extends FormRequest
{
    public const array LANGUAGES = [
        'es' => 'Español',
        'es_AR' => 'Español (Argentina)',
        'es_MX' => 'Español (México)',
        'es_ES' => 'Español (España)',
        'pt_BR' => 'Portugués (Brasil)',
        'en' => 'Inglés',
        'en_US' => 'Inglés (EE. UU.)',
    ];

    public const array BUTTON_TYPES = ['QUICK_REPLY' => 'Respuesta rápida', 'URL' => 'Ir a un sitio web', 'PHONE_NUMBER' => 'Llamar'];

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'body' => trim(str_replace("\r\n", "\n", (string) $this->input('body'))),
            'header' => trim((string) $this->input('header')) ?: null,
            'footer' => trim((string) $this->input('footer')) ?: null,
            'buttons' => array_values((array) $this->input('buttons', [])),
            'examples' => array_values((array) $this->input('examples', [])),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'agent_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language' => ['required', Rule::in(array_keys(self::LANGUAGES))],
            'category' => ['required', Rule::in(['MARKETING', 'UTILITY'])],
            'header' => ['nullable', 'string', 'max:60', 'not_regex:/[\n*_~`]|\{\{/'],
            'body' => ['required', 'string', 'max:1024'],
            'examples' => ['array'],
            'examples.*' => ['required', 'string', 'max:100'],
            'footer' => ['nullable', 'string', 'max:60', 'not_regex:/\n|\{\{/'],
            'buttons' => ['array', 'max:3'],
            'buttons.*.type' => ['required', Rule::in(array_keys(self::BUTTON_TYPES))],
            'buttons.*.text' => ['required', 'string', 'max:25'],
            'buttons.*.url' => ['nullable', 'required_if:buttons.*.type,URL', 'url:https', 'max:2000', 'not_regex:/\{\{/'],
            'buttons.*.phone' => ['nullable', 'required_if:buttons.*.type,PHONE_NUMBER', 'regex:/^\+?[0-9]{8,15}$/'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $body = (string) $this->input('body');
            preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body, $matches);
            $numbers = array_values(array_unique(array_map('intval', $matches[1])));
            sort($numbers);
            $count = TemplateComponents::countVariables($body);

            if ($numbers !== ($count === 0 ? [] : range(1, $count))) {
                $validator->errors()->add('body', 'Las variables tienen que ir numeradas en orden, sin saltear: {{1}}, {{2}}, {{3}}…');
            } elseif (preg_match('/^\{\{\s*\d+\s*\}\}|\{\{\s*\d+\s*\}\}$/', $body) === 1) {
                $validator->errors()->add('body', 'Meta no acepta que el mensaje empiece o termine con una variable: agregá texto antes y después.');
            } elseif (count((array) $this->input('examples')) !== $count) {
                $validator->errors()->add('examples', 'Completá un ejemplo para cada variable: Meta los usa para revisar la plantilla.');
            }

            if (preg_match('/\n{3,}/', $body) === 1) {
                $validator->errors()->add('body', 'Meta no acepta más de una línea en blanco seguida.');
            }
        }];
    }

    /**
     * The template's components as Meta's API expects them.
     *
     * @return list<array<string, mixed>>
     */
    public function components(): array
    {
        $components = [];

        if ($this->filled('header')) {
            $components[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $this->string('header')->toString()];
        }

        $body = ['type' => 'BODY', 'text' => $this->string('body')->toString()];
        if ($this->input('examples') !== []) {
            $body['example'] = ['body_text' => [array_values((array) $this->input('examples'))]];
        }
        $components[] = $body;

        if ($this->filled('footer')) {
            $components[] = ['type' => 'FOOTER', 'text' => $this->string('footer')->toString()];
        }

        $buttons = array_map(fn (array $b) => match ($b['type']) {
            'URL' => ['type' => 'URL', 'text' => $b['text'], 'url' => $b['url']],
            'PHONE_NUMBER' => ['type' => 'PHONE_NUMBER', 'text' => $b['text'], 'phone_number' => '+'.ltrim((string) $b['phone'], '+')],
            default => ['type' => 'QUICK_REPLY', 'text' => $b['text']],
        }, (array) $this->input('buttons'));

        if ($buttons !== []) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => array_values($buttons)];
        }

        return $components;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'El nombre solo admite minúsculas, números y guiones bajos.',
            'header.not_regex' => 'El encabezado no admite variables, saltos de línea ni formato (*, _, ~).',
            'footer.not_regex' => 'El pie no admite variables ni saltos de línea.',
            'buttons.*.url.not_regex' => 'El enlace del botón no admite variables.',
            'buttons.*.phone.regex' => 'Escribí el teléfono con código de país, solo números.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'agent_id' => 'agente', 'name' => 'nombre', 'language' => 'idioma', 'category' => 'categoría',
            'header' => 'encabezado', 'body' => 'mensaje', 'footer' => 'pie', 'examples.*' => 'ejemplo',
            'buttons.*.text' => 'texto del botón', 'buttons.*.url' => 'enlace', 'buttons.*.phone' => 'teléfono', 'buttons.*.type' => 'tipo de botón',
        ];
    }
}
