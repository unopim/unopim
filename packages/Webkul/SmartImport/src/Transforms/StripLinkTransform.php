<?php

namespace Webkul\SmartImport\Transforms;

use Webkul\SmartImport\Contracts\CellTransform;

/**
 * Drops the address that exports such as Notion's put behind a linked value: "Black (https://…)".
 */
class StripLinkTransform implements CellTransform
{
    /**
     * Validation rules for the options this transform accepts.
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Clean a filled cell value.
     */
    public function apply(string $value, array $options): string
    {
        return (string) preg_replace('/(?<=\S)\s+\(https?:\/\/[^\s()]+\)(?=\s*(?:,|$))/iu', '', $value);
    }
}
