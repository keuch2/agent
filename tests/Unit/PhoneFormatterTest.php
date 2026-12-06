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
