<?php

namespace Webkul\AdminApi\Http\Requests\Catalog;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Webkul\AdminApi\Http\Requests\ApiFormRequest;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Rules\AttributeTypes;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\LocaleRepository;

class ProductMediaRequest extends ApiFormRequest
{
    /**
     * Attribute types whose values are product media files.
     */
    public const array MEDIA_ATTRIBUTE_TYPES = [
        AttributeTypes::IMAGE_ATTRIBUTE_TYPE,
        AttributeTypes::FILE_ATTRIBUTE_TYPE,
        AttributeTypes::GALLERY_ATTRIBUTE_TYPE,
    ];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku'       => ['required', 'string'],
            'attribute' => ['required', 'string', Rule::exists('attributes', 'code')->whereIn('type', self::MEDIA_ATTRIBUTE_TYPES)],
            'channel'   => ['nullable', 'string', Rule::exists('channels', 'code')],
            'locale'    => ['nullable', 'string', Rule::exists('locales', 'code')->where('status', 1)],
        ];
    }

    /**
     * Refuse a locale the channel does not hold for a channel and locale scoped attribute.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['channel', 'locale']) || ! $this->isChannelLocaleScoped()) {
                return;
            }

            $channelCode = (string) ($this->input('channel') ?: core()->getDefaultChannelCode());
            $localeCode = (string) ($this->input('locale') ?: core()->getDefaultLocaleCodeFromDefaultChannel());
            $storedLocaleCode = app(LocaleRepository::class)->findOneByField('code', $localeCode)?->code ?? $localeCode;

            $channelHoldsLocale = (bool) app(ChannelRepository::class)->findOneByField('code', $channelCode)?->locales->contains('code', $storedLocaleCode);

            if (! $channelHoldsLocale) {
                $validator->errors()->add('locale', trans('validation.exists', ['attribute' => 'locale']));
            }
        }];
    }

    /**
     * Whether the requested attribute stores a value per channel and locale.
     */
    private function isChannelLocaleScoped(): bool
    {
        $attribute = app(AttributeRepository::class)->findOneByField('code', (string) $this->input('attribute'));

        return (bool) ($attribute?->value_per_channel && $attribute?->value_per_locale);
    }
}
