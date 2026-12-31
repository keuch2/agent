<?php

namespace App\Domain\Agents\Data;

/**
 * WhatsApp numbers as stored by Meta (digits with country code). Facebook and
 * Instagram contacts are stored as fb-<id> / ig-<id> (page-scoped IDs, not
 * phones): they show as the channel name.
 */
final class PhoneFormatter
{
    /**
     * @return 'whatsapp'|'facebook'|'instagram'
     */
    public static function channel(string $contact): string
    {
        return match (true) {
            str_starts_with($contact, 'fb-') => 'facebook',
            str_starts_with($contact, 'ig-') => 'instagram',
            default => 'whatsapp',
        };
    }

    public static function format(string $digits, bool $full): string
    {
        if (str_starts_with($digits, 'fb-')) {
            return 'Facebook';
        }
        if (str_starts_with($digits, 'ig-')) {
            return 'Instagram';
        }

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

    /**
     * The WhatsApp number of a contact as the phone of its card. Null for
     * Facebook and Instagram contacts, which have no phone.
     */
    public static function contactPhone(string $contact): ?string
    {
        return ctype_digit($contact) ? self::format($contact, true) : null;
    }

    /**
     * A phone typed by a person as WhatsApp expects it: digits with the
     * country code, no "+". A local Paraguayan mobile ("0981 123 456") gets
     * its 595. Null if it cannot be a phone number.
     */
    public static function normalize(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (strlen($digits) === 10 && str_starts_with($digits, '09')) {
            $digits = '595'.substr($digits, 1);
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 && ! str_starts_with($digits, '0') ? $digits : null;
    }
}
