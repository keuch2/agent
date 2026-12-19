<?php

namespace App\Domain\Broadcasts\Support;

use App\Domain\Leads\Models\Lead;

/**
 * Where each {{n}} of a template comes from in a broadcast: a field of the
 * lead (with a fallback for leads that do not have it) or a fixed text.
 * Meta rejects empty parameters, so a value is never empty.
 */
final class BroadcastVariables
{
    public const array SOURCES = [
        'name' => 'Nombre del lead',
        'first_name' => 'Primer nombre del lead',
        'company' => 'Empresa',
        'interest' => 'Servicio de interés',
        'email' => 'Email',
        'text' => 'Texto fijo',
    ];

    /**
     * @param  list<array{source: string, value: string}>  $mapping
     * @return list<string>
     */
    public static function resolve(array $mapping, ?Lead $lead, ?string $fallbackName = null): array
    {
        return array_map(function (array $variable) use ($lead, $fallbackName): string {
            $name = $lead?->displayName() ?? $fallbackName;
            $value = match ($variable['source']) {
                'name' => $name,
                'first_name' => $name === null ? null : (preg_split('/\s+/', trim($name))[0] ?? null),
                'company' => $lead?->company,
                'interest' => $lead?->interest,
                'email' => $lead?->email,
                default => null,
            };

            // Meta does not accept line breaks, tabs or long runs of spaces in a parameter.
            $clean = trim((string) preg_replace('/\s+/', ' ', (string) $value));

            return $clean !== '' ? $clean : $variable['value'];
        }, $mapping);
    }
}
