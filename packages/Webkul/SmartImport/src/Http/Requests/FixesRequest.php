<?php

namespace Webkul\SmartImport\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FixesRequest extends FormRequest
{
    /**
     * Determine whether the admin may make this request.
     */
    public function authorize(): bool
    {
        return bouncer()->hasPermission('data_transfer.smart_imports.create');
    }

    /**
     * Validate review answers and the requested catalog creation options.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fixes'             => ['sometimes', 'array', 'max:2000'],
            'fixes.*.column'    => ['required', 'string'],
            'fixes.*.value'     => ['nullable', 'string'],
            'fixes.*.option'    => ['nullable', 'string'],
            'fixes.*.from'      => ['nullable', 'string'],
            'fixes.*.text'      => ['nullable', 'string'],
            'create_options'    => ['sometimes', 'boolean'],
            'create_categories' => ['sometimes', 'boolean'],
            'create_families'   => ['sometimes', 'boolean'],
            'leave_empty'       => ['sometimes', 'boolean'],
            'include_warnings'  => ['sometimes', 'boolean'],
        ];
    }
}
