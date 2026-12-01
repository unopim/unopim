<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\Admin\DataGrids\Catalog\ProductDataGrid;

class ProductGridViewForm extends FormRequest
{
    /** Filter conditions are small; anything larger is not a grid state. */
    const MAX_PAYLOAD_BYTES = 65536;

    public function authorize(): bool
    {
        return bouncer()->hasPermission('catalog.products');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name'      => ['required', 'string', 'max:255'],
            'is_shared' => ['sometimes', 'boolean'],

            'payload'                       => ['required', 'array'],
            'payload.filters'               => ['present', 'array', 'max:50'],
            'payload.filters.*.index'       => ['required', 'string', 'max:255'],
            'payload.filters.*.value'       => ['present'],
            'payload.activeFilterIndices'   => ['present', 'array', 'max:50'],
            'payload.activeFilterIndices.*' => ['string', 'max:255'],
            'payload.columns'               => ['present', 'array', 'max:100'],
            'payload.columns.*'             => ['string', 'max:255'],
            'payload.sort'                  => ['present', 'array'],
            'payload.sort.column'           => ['nullable', 'string', 'max:255'],
            'payload.sort.order'            => ['nullable', 'in:asc,desc'],
            'payload.perPage'               => ['required', 'integer', Rule::in(resolve(ProductDataGrid::class)->getPerPageOptions())],
            'payload.channel'               => ['nullable', 'string', 'max:50'],
            'payload.locale'                => ['nullable', 'string', 'max:50'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $payload = $this->input('payload');

            if (is_array($payload) && strlen((string) json_encode($payload)) > self::MAX_PAYLOAD_BYTES) {
                $validator->errors()->add('payload', trans('admin::app.components.datagrid.filters.saved-filters.too-large'));
            }
        });
    }
}
