<?php

namespace App\Domain\Broadcasts\Support;

/**
 * The components of a WhatsApp template (as Meta's API returns them): what
 * variables it has, how it reads once filled in and what to send to Meta.
 *
 * Supported: text or media header, body, footer and buttons without
 * variables (quick reply, static URL, phone). Anything else (location header,
 * dynamic URL, codes, carousels, flows) is reported by unsupported().
 */
final readonly class TemplateComponents
{
    public const array MEDIA_FORMATS = ['IMAGE', 'VIDEO', 'DOCUMENT'];

    private const array STATIC_BUTTONS = ['QUICK_REPLY', 'URL', 'PHONE_NUMBER'];

    /**
     * @param  list<array<string, mixed>>  $components
     */
    public function __construct(private array $components) {}

    /**
     * @return array{header: int, body: int, media: string|null}
     */
    public function variables(): array
    {
        $header = $this->component('HEADER');
        $format = strtoupper((string) ($header['format'] ?? ''));

        return [
            'header' => $format === 'TEXT' ? self::countVariables((string) ($header['text'] ?? '')) : 0,
            'body' => self::countVariables((string) ($this->component('BODY')['text'] ?? '')),
            'media' => in_array($format, self::MEDIA_FORMATS, true) ? strtolower($format) : null,
        ];
    }

    /**
     * Why the portal cannot send this template, or null if it can.
     */
    public function unsupported(): ?string
    {
        $header = $this->component('HEADER');
        $format = strtoupper((string) ($header['format'] ?? 'TEXT'));

        if ($header !== null && $format !== 'TEXT' && ! in_array($format, self::MEDIA_FORMATS, true)) {
            return 'El encabezado de tipo '.strtolower($format).' todavía no se puede enviar desde el portal.';
        }

        foreach ($this->components as $component) {
            $type = strtoupper((string) ($component['type'] ?? ''));

            if (! in_array($type, ['HEADER', 'BODY', 'FOOTER', 'BUTTONS'], true)) {
                return 'Tiene un componente ('.strtolower($type).') que todavía no se puede enviar desde el portal.';
            }

            foreach ((array) ($component['buttons'] ?? []) as $button) {
                $kind = strtoupper((string) ($button['type'] ?? ''));

                if (! in_array($kind, self::STATIC_BUTTONS, true) || self::countVariables((string) ($button['url'] ?? '')) > 0) {
                    return 'Tiene un botón con datos variables, que todavía no se puede enviar desde el portal.';
                }
            }
        }

        if ($this->component('BODY') === null) {
            return 'No tiene cuerpo de mensaje.';
        }

        return null;
    }

    /**
     * @return array{header: string|null, media: string|null, body: string, footer: string|null, buttons: list<array{type: string, text: string}>}
     */
    public function preview(): array
    {
        $header = $this->component('HEADER');
        $format = strtoupper((string) ($header['format'] ?? ''));

        return [
            'header' => $format === 'TEXT' ? (string) ($header['text'] ?? '') : null,
            'media' => in_array($format, self::MEDIA_FORMATS, true) ? strtolower($format) : null,
            'body' => (string) ($this->component('BODY')['text'] ?? ''),
            'footer' => ($footer = $this->component('FOOTER')) === null ? null : (string) ($footer['text'] ?? ''),
            'buttons' => array_values(array_map(
                fn ($b) => ['type' => strtoupper((string) ($b['type'] ?? '')), 'text' => (string) ($b['text'] ?? '')],
                (array) ($this->component('BUTTONS')['buttons'] ?? []),
            )),
        ];
    }

    /**
     * The message as the contact reads it, for the agent's memory.
     *
     * @param  list<string>  $header
     * @param  list<string>  $body
     */
    public function render(array $header, array $body): string
    {
        $preview = $this->preview();
        $lines = [];

        if ($preview['header'] !== null && $preview['header'] !== '') {
            $lines[] = self::fill($preview['header'], $header);
        }

        $lines[] = self::fill($preview['body'], $body);

        if ($preview['footer'] !== null && $preview['footer'] !== '') {
            $lines[] = $preview['footer'];
        }

        if ($preview['buttons'] !== []) {
            $lines[] = 'Botones: '.implode(' | ', array_column($preview['buttons'], 'text'));
        }

        return implode("\n\n", $lines);
    }

    /**
     * The `components` of a template message for Meta's messages endpoint.
     *
     * @param  list<string>  $header
     * @param  list<string>  $body
     * @return list<array<string, mixed>>
     */
    public function payload(array $header, array $body, ?string $mediaUrl): array
    {
        $components = [];
        $media = $this->variables()['media'];

        if ($media !== null) {
            $components[] = ['type' => 'header', 'parameters' => [['type' => $media, $media => ['link' => (string) $mediaUrl]]]];
        } elseif ($header !== []) {
            $components[] = ['type' => 'header', 'parameters' => array_map(fn (string $v) => ['type' => 'text', 'text' => $v], $header)];
        }

        if ($body !== []) {
            $components[] = ['type' => 'body', 'parameters' => array_map(fn (string $v) => ['type' => 'text', 'text' => $v], $body)];
        }

        return $components;
    }

    /**
     * Highest {{n}} in the text (Meta requires them to be 1..n).
     */
    public static function countVariables(string $text): int
    {
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $text, $matches);

        return $matches[1] === [] ? 0 : max(array_map('intval', $matches[1]));
    }

    /**
     * @param  list<string>  $values
     */
    public static function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn (array $m) => $values[(int) $m[1] - 1] ?? $m[0],
            $text,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function component(string $type): ?array
    {
        foreach ($this->components as $component) {
            if (strtoupper((string) ($component['type'] ?? '')) === $type) {
                return $component;
            }
        }

        return null;
    }
}
