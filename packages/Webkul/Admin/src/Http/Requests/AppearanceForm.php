<?php

namespace Webkul\Admin\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Webkul\Admin\Helpers\CustomCss;
use Webkul\Admin\Http\Requests\Concerns\RemapsFileArrayErrors;
use Webkul\Core\Rules\FileMimeExtensionMatch;

class AppearanceForm extends FormRequest
{
    use RemapsFileArrayErrors;

    /**
     * Extensions accepted for the admin logo.
     *
     * @var array<int, string>
     */
    const LOGO_EXTENSIONS = ['bmp', 'jpeg', 'jpg', 'png', 'webp'];

    /**
     * Extensions accepted for the favicon.
     *
     * @var array<int, string>
     */
    const FAVICON_EXTENSIONS = ['ico', 'jpeg', 'jpg', 'png', 'webp'];

    /**
     * Maximum admin logo size in kilobytes.
     */
    const LOGO_MAX_SIZE = 2048;

    /**
     * Maximum favicon size in kilobytes.
     */
    const FAVICON_MAX_SIZE = 1024;

    /**
     * Determine whether the user is authorized.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules.
     */
    public function rules(): array
    {
        $logoImageRules = $this->imageRules(self::LOGO_EXTENSIONS, self::LOGO_MAX_SIZE);
        $faviconRules = $this->imageRules(self::FAVICON_EXTENSIONS, self::FAVICON_MAX_SIZE, false);

        return [
            'custom_css' => [
                'bail',
                'nullable',
                'string',
                'max:'.CustomCss::MAX_LENGTH,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (app(CustomCss::class)->sanitize($value) === '' && trim($value) !== '') {
                        $fail(trans('admin::app.settings.appearance.custom-css-invalid'));
                    }
                },
            ],
            ...$this->uploadRules('logo_image', $logoImageRules),
            ...$this->uploadRules('logo_image_dark', $logoImageRules),
            ...$this->uploadRules('favicon', $faviconRules),
            ...$this->uploadRules('favicon_dark', $faviconRules),
        ];
    }

    /**
     * Apply the image rules to a field sent either as a scalar file or as a media-component array.
     *
     * @param  array<int, mixed>  $rules
     * @return array<string, array<int, mixed>>
     */
    private function uploadRules(string $field, array $rules): array
    {
        return [
            $field      => $this->file($field) instanceof UploadedFile ? $rules : ['nullable'],
            $field.'.*' => $rules,
        ];
    }

    /**
     * Get the display names for the uploaded files.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'logo_image'        => trans('admin::app.settings.appearance.logo'),
            'logo_image.*'      => trans('admin::app.settings.appearance.logo'),
            'logo_image_dark'   => trans('admin::app.settings.appearance.dark-logo'),
            'logo_image_dark.*' => trans('admin::app.settings.appearance.dark-logo'),
            'favicon'           => trans('admin::app.settings.appearance.favicon'),
            'favicon.*'         => trans('admin::app.settings.appearance.favicon'),
            'favicon_dark'      => trans('admin::app.settings.appearance.dark-favicon'),
            'favicon_dark.*'    => trans('admin::app.settings.appearance.dark-favicon'),
        ];
    }

    /**
     * Get the fields the media component posts as arrays.
     *
     * @return list<string>
     */
    protected function fileArrayFields(): array
    {
        return ['logo_image', 'logo_image_dark', 'favicon', 'favicon_dark'];
    }

    /**
     * Build authoritative rules for both scalar and media-component array uploads.
     *
     * @param  array<int, string>  $extensions
     * @return array<int, mixed>
     */
    private function imageRules(array $extensions, int $maxKilobytes, bool $requireImage = true): array
    {
        return [
            'nullable',
            $requireImage ? 'image' : 'file',
            'mimes:'.implode(',', $extensions),
            'max:'.$maxKilobytes,
            new FileMimeExtensionMatch,
        ];
    }
}
