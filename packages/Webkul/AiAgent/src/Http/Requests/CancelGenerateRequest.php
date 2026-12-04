<?php

namespace Webkul\AiAgent\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CancelGenerateRequest extends FormRequest
{
    /**
     * Only admins who can generate products from images can stop a run.
     */
    public function authorize(): bool
    {
        return bouncer()->hasPermission('ai-agent.generate');
    }

    /**
     * Get the validation rules.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'request_id' => ['required', 'uuid'],
        ];
    }
}
