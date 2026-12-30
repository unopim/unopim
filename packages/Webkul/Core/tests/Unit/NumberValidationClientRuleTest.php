<?php

use Webkul\Core\Helpers\ClientValidationRules;

it('accepts signed decimals for number fields without requiring digits only', function (): void {
    $rules = ClientValidationRules::forField(false, 'text', 0, 'number', null);

    expect(json_decode($rules, true, flags: JSON_THROW_ON_ERROR))->toBe(['decimal' => true]);
});
