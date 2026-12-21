<?php

namespace Webkul\Product\Validator;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Product\Type\AbstractType;

class ProductValuesValidator
{
    protected $channelLocaleValuesValidator;

    protected $channelValuesValidator;

    protected $localeValuesValidator;

    protected $sectionsValidator;

    protected $commonValidator;

    protected $categoriesValidator;

    protected $associationsValidator;

    protected $templatesValidator;

    /**
     * @return self
     */
    public function __construct(
        protected ChannelRepository $channelRepository,
        protected LocaleRepository $localeRepository,
        protected AttributeService $attributeService
    ) {
        $this->initializeValidators();
    }

    /**
     * Validate different sections data in product values json
     *
     * @throws ValidationException
     */
    public function validate(
        mixed $data,
        array $options = [],
        ?int $productId = null,
        ?int $attributeFamilyId = null
    ): void {
        $this->sectionsValidator->validate($data, $options);
        $this->validateFamilyAttributes($data, $attributeFamilyId);

        $channels = $this->channelRepository->all();

        $channelsAndLocales = [];

        $locales = [];

        foreach ($channels as $channel) {
            $channelLocales = $channel->locales->pluck('code')->toArray();

            $channelsAndLocales[$channel->code] = $channelLocales;

            $locales = array_unique(array_merge($locales, $channelLocales));
        }

        $channelCodes = $channels->pluck('code')->toArray();

        $this->commonValidator->validate(data: $data, id: $productId);

        $this->channelLocaleValuesValidator->validate(data: $data, channelsAndLocales: $channelsAndLocales, id: $productId);

        $this->channelValuesValidator->validate(data: $data, channels: $channelCodes, id: $productId);

        $this->localeValuesValidator->validate(data: $data, locales: $locales, id: $productId);

        $this->categoriesValidator->validate(data: $data[AbstractType::CATEGORY_VALUES_KEY] ?? []);

        $this->associationsValidator->validate(data: $data[AbstractType::ASSOCIATION_VALUES_KEY] ?? []);

        $this->templatesValidator->validate(data: $data, productId: $productId);
    }

    /**
     * Validate different sections data in product values json
     *
     * @throws ValidationException
     */
    public function validateOnlyExistingSectionData(
        mixed $data,
        array $options = [],
        ?int $productId = null,
        ?int $attributeFamilyId = null
    ): void {
        $this->sectionsValidator->validate($data, $options);
        $this->validateFamilyAttributes($data, $attributeFamilyId);

        $channelsAndLocales = [];
        $locales = [];
        $channelCodes = [];

        $hasChannelLocaleSection = false;
        $hasChannelSection = false;
        $hasLocaleSection = false;

        foreach ([AbstractType::CHANNEL_LOCALE_VALUES_KEY, AbstractType::CHANNEL_VALUES_KEY, AbstractType::LOCALE_VALUES_KEY] as $key) {
            if (isset($data[$key])) {
                $hasChannelLocaleSection = $hasChannelLocaleSection || ($key === AbstractType::CHANNEL_LOCALE_VALUES_KEY);
                $hasChannelSection = $hasChannelSection || ($key === AbstractType::CHANNEL_VALUES_KEY);
                $hasLocaleSection = $hasLocaleSection || ($key === AbstractType::LOCALE_VALUES_KEY);
            }
        }

        if ($hasChannelLocaleSection || $hasChannelSection || $hasLocaleSection) {
            $channels = $this->channelRepository->all();

            foreach ($channels as $channel) {
                $channelLocales = $channel->locales->pluck('code')->toArray();
                $channelCode = $channel->code;

                if ($hasChannelLocaleSection) {
                    $channelsAndLocales[$channelCode] = $channelLocales;
                }

                if ($hasLocaleSection) {
                    $locales = array_unique(array_merge($locales, $channelLocales));
                }

                if ($hasChannelSection) {
                    $channelCodes[] = $channelCode;
                }
            }
        }

        if (isset($data[AbstractType::COMMON_VALUES_KEY])) {
            $this->commonValidator->validate(data: $data, id: $productId);
        }

        if ($hasChannelLocaleSection) {
            $this->channelLocaleValuesValidator->validate(data: $data, channelsAndLocales: $channelsAndLocales, id: $productId);
        }

        if ($hasChannelSection) {
            $this->channelValuesValidator->validate(data: $data, channels: $channelCodes, id: $productId);
        }

        if ($hasLocaleSection) {
            $this->localeValuesValidator->validate(data: $data, locales: $locales, id: $productId);
        }

        if (isset($data[AbstractType::CATEGORY_VALUES_KEY])) {
            $this->categoriesValidator->validate(data: $data[AbstractType::CATEGORY_VALUES_KEY]);
        }

        if (isset($data[AbstractType::ASSOCIATION_VALUES_KEY])) {
            $this->associationsValidator->validate(data: $data[AbstractType::ASSOCIATION_VALUES_KEY]);
        }

        $this->templatesValidator->validate(data: $data, productId: $productId);
    }

    /**
     * Reject submitted product attribute values that are not assigned to the product family.
     *
     * @throws ValidationException
     */
    private function validateFamilyAttributes(mixed $data, ?int $familyId): void
    {
        if ($familyId === null || ! is_array($data)) {
            return;
        }

        $family = AttributeFamily::query()->find($familyId);

        if (! $family) {
            return;
        }

        $familyAttributeCodes = $family->customAttributes()
            ->pluck('attributes.code')
            ->all();

        $variantStructureIds = DB::table('variant_structures')
            ->where('attribute_family_id', $familyId)
            ->pluck('id');

        $variantStructureAttributeCodes = DB::table('variant_structure_axes')
            ->join('attributes', 'attributes.id', '=', 'variant_structure_axes.attribute_id')
            ->whereIn('variant_structure_axes.variant_structure_id', $variantStructureIds)
            ->pluck('attributes.code')
            ->merge(
                DB::table('variant_structure_attributes')
                    ->join('attributes', 'attributes.id', '=', 'variant_structure_attributes.attribute_id')
                    ->whereIn('variant_structure_attributes.variant_structure_id', $variantStructureIds)
                    ->pluck('attributes.code')
            )
            ->all();

        $familyAttributeCodes = array_unique(array_merge($familyAttributeCodes, $variantStructureAttributeCodes));

        $attributePaths = [];

        $commonValues = $data[AbstractType::COMMON_VALUES_KEY] ?? [];

        foreach (is_array($commonValues) ? $commonValues : [] as $code => $_value) {
            $attributePaths['common.'.$code] = (string) $code;
        }

        foreach (($data[AbstractType::LOCALE_VALUES_KEY] ?? []) as $locale => $attributes) {
            foreach (is_array($attributes) ? $attributes : [] as $code => $_value) {
                $attributePaths['locale_specific.'.$locale.'.'.$code] = (string) $code;
            }
        }

        foreach (($data[AbstractType::CHANNEL_VALUES_KEY] ?? []) as $channel => $attributes) {
            foreach (is_array($attributes) ? $attributes : [] as $code => $_value) {
                $attributePaths['channel_specific.'.$channel.'.'.$code] = (string) $code;
            }
        }

        foreach (($data[AbstractType::CHANNEL_LOCALE_VALUES_KEY] ?? []) as $channel => $locales) {
            foreach (is_array($locales) ? $locales : [] as $locale => $attributes) {
                foreach (is_array($attributes) ? $attributes : [] as $code => $_value) {
                    $attributePaths['channel_locale_specific.'.$channel.'.'.$locale.'.'.$code] = (string) $code;
                }
            }
        }

        $errors = [];

        foreach ($attributePaths as $path => $code) {
            if ($code !== 'sku' && ! in_array($code, $familyAttributeCodes, true)) {
                $errors[$path][] = 'The attribute "'.$code.'" is not part of the product family "'.$family->code.'".';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Validation rules to be used on the data
     */
    private function initializeValidators(): void
    {
        $this->channelLocaleValuesValidator = new ChannelLocaleValuesValidator($this->channelRepository, $this->attributeService);

        $this->channelValuesValidator = new ChannelValuesValidator($this->channelRepository, $this->attributeService);

        $this->localeValuesValidator = new LocaleValuesValidator($this->channelRepository, $this->attributeService);

        $this->sectionsValidator = new SectionsValidator;

        $this->commonValidator = new CommonValuesValidator($this->attributeService);

        $this->categoriesValidator = new ProductCategoriesValidator;

        $this->associationsValidator = new ProductAssociationsValidator;

        $this->templatesValidator = resolve(ProductTemplatesValidator::class);
    }
}
