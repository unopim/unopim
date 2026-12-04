<?php

namespace Webkul\Product\Rules;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Contracts\DisplayImageResolver;

class FamilyDisplayAttribute
{
    /**
     * Accept a text attribute, by id or code, to show as the product title.
     */
    public static function title(string $column = 'id'): Exists
    {
        return Rule::exists('attributes', $column)->whereIn('type', AttributeFamily::TITLE_ATTRIBUTE_TYPES);
    }

    /**
     * Accept an attribute, by id or code, of a type that can provide the product image.
     */
    public static function image(string $column = 'id'): Exists
    {
        return Rule::exists('attributes', $column)->whereIn('type', app(DisplayImageResolver::class)->types());
    }
}
