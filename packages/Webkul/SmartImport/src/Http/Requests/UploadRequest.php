<?php

namespace Webkul\SmartImport\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class UploadRequest extends FormRequest
{
    /**
     * Determine whether the admin may make this request.
     */
    public function authorize(): bool
    {
        return bouncer()->hasPermission('data_transfer.smart_imports.create');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'extensions:'.implode(',', config('smart_import.extensions', [])),
                'mimetypes:'.implode(',', config('smart_import.mime_types', [])),
                File::default()->max(self::maxKilobytes((string) $this->file('file')?->getClientOriginalExtension())),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => trans('smart-import::app.upload.file')];
    }

    /**
     * Largest file of this extension the import takes, uploaded or fetched by a feed: archives hold images, so they may be larger.
     */
    public static function maxKilobytes(string $extension): int
    {
        return strtolower($extension) === 'zip'
            ? (int) config('image_import.max_upload_kilobytes', 102400)
            : (int) config('smart_import.limits.file_kilobytes');
    }
}
