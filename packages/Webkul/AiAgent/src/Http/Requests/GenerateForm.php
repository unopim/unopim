<?php

namespace Webkul\AiAgent\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateForm extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return bouncer()->hasPermission('ai-agent.generate')
            && bouncer()->hasPermission('catalog.products.create');
    }

    /**
     * Get the validation rules.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'images'        => ['required', 'array', 'min:1', 'max:10'],
            'images.*'      => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:10240'],
            'platform_id'   => ['nullable', 'required_without:credential_id', 'integer', Rule::exists('magic_ai_platforms', 'id')->where('status', true)],
            'credential_id' => ['nullable', 'required_without:platform_id', 'integer', 'exists:ai_agent_credentials,id'],
            'instruction'   => ['nullable', 'string', 'max:2000'],
            'request_id'    => ['nullable', 'uuid'],
        ];
    }

    /**
     * Custom messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'images.required'              => trans('ai-agent::app.generate.validation.images-required'),
            'images.*.image'               => trans('ai-agent::app.generate.validation.image-invalid'),
            'images.*.max'                 => trans('ai-agent::app.generate.validation.image-too-large'),
            'credential_id.required'       => trans('ai-agent::app.generate.validation.credential-required'),
            'platform_id.required_without' => trans('ai-agent::app.generate.validation.platform-required'),
            'platform_id.exists'           => trans('ai-agent::app.generate.validation.platform-unavailable'),
        ];
    }
}
