<?php

namespace Webkul\CalculatedAttribute\Listeners;

use Webkul\Attribute\Models\Attribute;

/**
 * Stores the formula submitted with an attribute create or update.
 *
 * The `formula` column is added by this package's migration, so it is not
 * fillable on the core model. Only the admin and REST attribute controllers
 * dispatch `catalog.attribute.create.after` / `update.after`, and both have
 * validated `formula` through `catalog.attribute.validate.rules` before that,
 * so the value read here is always a validated one from an attribute write.
 * Any other code path that saves an attribute leaves the formula untouched.
 */
class PersistAttributeFormula
{
    /**
     * Persist the submitted formula on a calculated attribute.
     *
     * A partial update that does not mention `formula` keeps the stored one.
     *
     * @param  Attribute|null  $attribute
     */
    public function handle($attribute): void
    {
        if (! $attribute instanceof Attribute || $attribute->type !== Attribute::CALCULATED_FIELD_TYPE) {
            return;
        }

        if (! request()->exists('formula')) {
            return;
        }

        $submitted = request()->input('formula');

        $formula = trim(is_string($submitted) ? $submitted : '');

        $attribute->forceFill(['formula' => $formula === '' ? null : $formula])->save();
    }
}
