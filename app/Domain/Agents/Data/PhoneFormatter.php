<?php

namespace App\Domain\Agents\Data;

/**
 * WhatsApp numbers as stored by Meta (digits with country code).
 */
final class PhoneFormatter
{
    public static function format(string $digits, bool $full): string
    {
        $digits = preg_replace('/\D/', '', $digits) ?? '';

        if (str_starts_with($digits, '595') && strlen($digits) === 12) {
            $groups = ['595', substr($digits, 3, 3), substr($digits, 6, 3), substr($digits, 9)];
            if (! $full) {
                $groups[2] = '•••';
            }

            return '+'.implode(' ', $groups);
        }

        if ($full || strlen($digits) < 8) {
            return '+'.$digits;
        }

        return '+'.substr($digits, 0, 4).' ••• '.substr($digits, -3);
    }
}
