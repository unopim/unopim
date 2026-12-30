<?php

return [
    'invalid'           => 'Invalid product attribute filter.',
    'unsupported'       => 'Filter on property ":attribute" is not supported or does not support operator ":operator".',
    'missing'           => 'Value is missing for the property ":attribute".',
    'array'             => 'Filter ":attribute" with operator ":operator" expects a array value.',
    'range'             => 'Filter ":attribute" with operator ":operator" expects a array of exactly two values.',
    'scalar'            => 'Filter ":attribute" with operator ":operator" does not support a array value.',
    'option'            => 'Filter ":attribute" expects option codes as values.',
    'boolean'           => 'Filter ":attribute" expects a boolean value: true, false, 1 or 0.',
    'numeric'           => 'Filter ":attribute" expects a numeric value.',
    'date'              => 'Filter ":attribute" expects a date value in the "Y-m-d" format, e.g. "2026-01-31".',
    'locale-required'   => 'Filter on attribute ":attribute" requires a "locale" because the attribute is localizable.',
    'locale-unknown'    => 'Locale ":locale" of the filter on attribute ":attribute" does not exist.',
    'channel-required'  => 'Filter on attribute ":attribute" requires a "channel" because the attribute is channel-specific.',
    'channel-unknown'   => 'Channel ":channel" of the filter on attribute ":attribute" does not exist.',
    'currency-required' => 'Filter on price attribute ":attribute" requires a "currency".',
    'currency-unknown'  => 'Currency ":currency" of the filter on attribute ":attribute" does not exist.',
];
