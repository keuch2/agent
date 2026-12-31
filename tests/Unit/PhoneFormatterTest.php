<?php

use App\Domain\Agents\Data\PhoneFormatter;

it('formats and masks WhatsApp numbers', function () {
    expect(PhoneFormatter::format('595981123456', true))->toBe('+595 981 123 456')
        ->and(PhoneFormatter::format('595981123456', false))->toBe('+595 981 ••• 456');
});

it('shows Facebook and Instagram contacts as the channel', function () {
    expect(PhoneFormatter::format('fb-27123456789', true))->toBe('Facebook')
        ->and(PhoneFormatter::format('ig-17841400000000', false))->toBe('Instagram');
});

it('gives the WhatsApp number as the contact phone, and none for other channels', function () {
    expect(PhoneFormatter::contactPhone('595981123456'))->toBe('+595 981 123 456')
        ->and(PhoneFormatter::contactPhone('5491122334455'))->toBe('+5491122334455')
        ->and(PhoneFormatter::contactPhone('fb-27123456789'))->toBeNull()
        ->and(PhoneFormatter::contactPhone('ig-17841400000000'))->toBeNull()
        ->and(PhoneFormatter::contactPhone(''))->toBeNull();
});
