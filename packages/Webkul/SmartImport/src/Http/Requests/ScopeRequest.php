<?php

namespace Webkul\SmartImport\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\SmartImport\Services\ChannelScope;

class ScopeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return bouncer()->hasPermission('data_transfer.smart_imports.create') && ChannelScope::isAllowed();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind'    => ['required', 'string', Rule::in(ChannelScope::KINDS)],
            'code'    => ['required', 'string', 'max:20'],
            'replace' => ['sometimes', 'boolean'],
        ];
    }
}
