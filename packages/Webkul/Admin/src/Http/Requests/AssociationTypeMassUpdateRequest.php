<?php

namespace Webkul\Admin\Http\Requests;

class AssociationTypeMassUpdateRequest extends SelectableMassUpdateRequest
{
    /**
     * Restrict the selected association types to a valid status change.
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'value' => ['required', 'boolean'],
        ];
    }
}
