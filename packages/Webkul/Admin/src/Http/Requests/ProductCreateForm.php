<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\Core\Rules\Sku;
use Webkul\Product\Helpers\ProductType;

/**
 * Validates the create-product modal. Each field bails on its first failure so a
 * malformed value (an array SKU, a non-numeric or out-of-range family id) never
 * reaches the database or the product type resolver. The family id is capped at
 * the PostgreSQL integer maximum, where a larger value makes the lookup itself fail.
 */
class ProductCreateForm extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        abort_unless(bouncer()->hasPermission('catalog.products.create'), 403, trans('admin::app.common.unauthorized'));

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type'                => ['bail', 'required', 'string', Rule::in(array_keys(ProductType::getCreatableTypes()))],
            'attribute_family_id' => ['bail', 'required', 'integer', 'min:1', 'max:2147483647', 'exists:attribute_families,id'],
            'sku'                 => ['bail', 'required', 'string', new Sku, 'unique:products,sku'],
        ];
    }

    /**
     * Get the custom attribute names for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $type = $this->input('type');

        return [
            'type'                => trans('admin::app.catalog.products.index.create.type'),
            'attribute_family_id' => trans('admin::app.catalog.products.index.create.family'),
            'sku'                 => ProductType::identifierLabel(is_string($type) ? $type : null),
        ];
    }
}
