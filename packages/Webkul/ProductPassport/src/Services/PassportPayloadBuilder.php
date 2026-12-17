<?php

namespace Webkul\ProductPassport\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Contracts\Attribute as AttributeContract;
use Webkul\Core\Traits\HtmlPurifier;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Models\Product;
use Webkul\Product\Type\AbstractType;
use Webkul\ProductPassport\Contracts\PassportTemplateField as PassportTemplateFieldContract;
use Webkul\ProductPassport\Enums\PassportFieldRole;
use Webkul\ProductPassport\Enums\PassportFieldSource;
use Webkul\Publication\Contracts\PayloadBuilder;
use Webkul\Publication\DataTransferObjects\PublicationContext;

/**
 * Builds the public DPP payload from the passport template bound to the product's
 * attribute family — the leak control. A product whose family has no enabled
 * template publishes no fields at all.
 */
class PassportPayloadBuilder implements PayloadBuilder
{
    use HtmlPurifier;

    private const DOCUMENT_TYPES = ['file', 'image'];

    private const DEFAULT_SECTION = 'passport';

    /**
     * How much of a document the copy spool keeps in memory before it spills to a temp file.
     */
    private const SPOOL_MEMORY_BYTES = 2 * 1024 * 1024;

    private ?ProductValuesRenderer $productValuesRenderer = null;

    public function __construct(
        private readonly PassportTemplateResolver $templates,
    ) {}

    /**
     * A field sourced from a WYSIWYG attribute additionally carries `is_rich_text`
     * and a markup-free `value_text` sibling for consumers such as JSON-LD; every
     * other field keeps the plain `code`/`label`/`value`/`section` shape, so the
     * checksum of a passport without rich text is unchanged and republishing it
     * mints no new version.
     */
    public function build(Product $product, PublicationContext $context): array
    {
        $channelCode = $context->channel->code;
        $localeCode = $context->locale->code;

        $template = $this->templates->forProduct($product);

        // resolvedValues() rebuilds a non-memoizing resolver each call; skip the ancestor walk for non-variants.
        $values = empty($product->parent_id) ? ($product->values ?? []) : $product->resolvedValues();

        // Tiers live under `publication.*`: this package's config is merged into the `publication` namespace.
        $order = config('publication.tiers.order', ['consumer']);
        $default = config('publication.tiers.default', 'consumer');

        $tiers = array_fill_keys($order, ['fields' => [], 'documents' => []]);

        $identifier = ['gtin' => null, 'model' => null, 'batch' => null];

        $sections = [];

        $fields = $template?->fields ?? [];

        $publishedCodes = $this->publishedCodes($fields, $order, $default);

        $renderedValues = [];

        $remainingBytes = ProductValuesRenderer::MAX_READ_RENDERED_BYTES;

        foreach ($fields as $field) {
            $tier = $this->tierOf($field, $order, $default);

            $renderedValues[$tier] ??= $this->productValuesRenderer()->renderScope(
                $this->publishedValues($values, $publishedCodes[$tier], $channelCode, $localeCode),
                $channelCode,
                $localeCode,
                $remainingBytes,
            );

            $raw = $this->rawValue($field, $renderedValues[$tier], $channelCode, $localeCode);

            if ($field->role instanceof PassportFieldRole) {
                $identifier[$field->role->value] = $raw === null || $raw === '' ? null : (string) $raw;

                continue;
            }

            if ($raw === null || $raw === '') {
                continue;
            }

            $label = $field->getTranslatedValueWithFallback('label', $localeCode) ?: '['.$field->code.']';

            $sectionKey = $field->section->code ?? self::DEFAULT_SECTION;

            $sections[$sectionKey] ??= [
                'key'   => $sectionKey,
                'label' => $this->sectionLabel($field, $localeCode),
            ];

            if ($this->isDocument($field)) {
                $tiers[$tier]['documents'][] = $this->document($field, $context, $localeCode, $label, (string) $raw);

                continue;
            }

            $formattedValue = $this->formatValue($field, $raw, $channelCode);

            $entry = [
                'code'    => $field->code,
                'label'   => $label,
                'value'   => $formattedValue,
                'section' => $sectionKey,
            ];

            if ($this->isRichText($field)) {
                $entry += ['value_text' => $this->toPlainText($formattedValue), 'is_rich_text' => true];
            }

            $tiers[$tier]['fields'][] = $entry;
        }

        $base = $order[0];

        return [
            'identifier' => $identifier,
            'operator'   => [
                'name'              => (string) (core()->getConfigData('catalog.product_passport.settings.operator_name', $channelCode) ?? ''),
                'address'           => (string) (core()->getConfigData('catalog.product_passport.settings.operator_address', $channelCode) ?? ''),
                'eu_representative' => (string) (core()->getConfigData('catalog.product_passport.settings.operator_eu_rep', $channelCode) ?? ''),
            ],
            // `sections`/`documents` carry the base tier (single-tier shape); `tiers` is the full partition for signed elevation.
            'sections'  => $this->sectionsFor($sections, $tiers[$base]['fields'], $localeCode),
            'documents' => $tiers[$base]['documents'],
            'tiers'     => $tiers,
            // Identity/rebuild metadata ONLY — Publisher excludes `meta` from the checksum, so content placed here never affects dedupe.
            'meta' => [
                'uuid'     => $context->uuid,
                'url'      => $context->url,
                'locale'   => $localeCode,
                'channel'  => $channelCode,
                'built_at' => now()->toIso8601String(),
                'template' => $template?->code,
            ],
        ];
    }

    /**
     * Get the product values renderer instance.
     */
    private function productValuesRenderer(): ProductValuesRenderer
    {
        return $this->productValuesRenderer ??= app(ProductValuesRenderer::class);
    }

    private function tierOf(PassportTemplateFieldContract $field, array $order, string $default): string
    {
        if ($field->role instanceof PassportFieldRole) {
            return $order[0];
        }

        return in_array($field->tier->value, $order, true) ? $field->tier->value : $default;
    }

    private function publishedCodes(iterable $fields, array $order, string $default): array
    {
        $codes = array_fill_keys($order, []);

        foreach ($fields as $field) {
            $code = $field->source_type === PassportFieldSource::Attribute ? $field->attribute?->code : null;

            if ($code === null) {
                continue;
            }

            $from = (int) array_search($this->tierOf($field, $order, $default), $order, true);

            foreach (array_slice($order, $from) as $tier) {
                $codes[$tier][] = $code;
            }
        }

        return $codes;
    }

    private function publishedValues(array $values, array $codes, string $channelCode, string $localeCode): array
    {
        $published = [];

        foreach ([
            [AbstractType::COMMON_VALUES_KEY],
            [AbstractType::LOCALE_VALUES_KEY, $localeCode],
            [AbstractType::CHANNEL_VALUES_KEY, $channelCode],
            [AbstractType::CHANNEL_LOCALE_VALUES_KEY, $channelCode, $localeCode],
        ] as $path) {
            $scope = data_get($values, $path);

            if (is_array($scope)) {
                data_set($published, $path, array_intersect_key($scope, array_flip($codes)));
            }
        }

        return $published;
    }

    /**
     * A fixed field publishes the same localized text for every product; an
     * attribute field reads the product's own value for this channel and locale.
     *
     * @param  array<string, mixed>  $values
     */
    private function rawValue(
        PassportTemplateFieldContract $field,
        array $values,
        string $channelCode,
        string $localeCode,
    ): mixed {
        if ($field->source_type === PassportFieldSource::Fixed) {
            return $field->getTranslatedValueWithFallback('fixed_value', $localeCode);
        }

        return $field->attribute?->getValueFromProductValues($values, $channelCode, $localeCode);
    }

    /**
     * Every section that published a field at any tier is listed, so an elevated
     * view can place its fields under their own heading; `fields` holds only the
     * base tier, and a section left empty there is not rendered.
     *
     * @param  array<string, array{key: string, label: string}>  $sections
     * @param  list<array{code: string, label: string, value: string, section: string}>  $fields
     * @return list<array{key: string, label: string, fields: list<array<string, string>>}>
     */
    private function sectionsFor(array $sections, array $fields, string $localeCode): array
    {
        $grouped = [];

        foreach ($fields as $field) {
            $grouped[$field['section']][] = $field;
        }

        $payload = [];

        foreach ($sections as $key => $section) {
            $payload[] = [
                'key'    => $key,
                'label'  => $section['label'] ?: trans('passport::app.public.sections.passport', [], $localeCode),
                'fields' => $grouped[$key] ?? [],
            ];
        }

        return $payload;
    }

    private function sectionLabel(PassportTemplateFieldContract $field, string $localeCode): string
    {
        $section = $field->section;

        if ($section === null) {
            return trans('passport::app.public.sections.passport', [], $localeCode);
        }

        return $section->getTranslatedValueWithFallback('name', $localeCode) ?: $section->code;
    }

    private function isDocument(PassportTemplateFieldContract $field): bool
    {
        return $field->source_type === PassportFieldSource::Attribute
            && in_array($field->attribute?->type, self::DOCUMENT_TYPES, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function document(
        PassportTemplateFieldContract $field,
        PublicationContext $context,
        string $localeCode,
        string $label,
        string $raw,
    ): array {
        $kind = $field->attribute?->type === 'image' ? 'image' : 'document';

        /**
         * A preview must not write to the asset disk: the document is emitted with a
         * `preview` marker and no servable path, so the template shows the label as
         * "available after publish" instead of a live download link.
         */
        if ($context->preview) {
            return [
                'code'    => $field->code,
                'label'   => $label,
                'kind'    => $kind,
                'preview' => true,
            ];
        }

        $copied = $this->copyToAssetDisk($context->uuid, $localeCode, $field->code, $raw);

        return array_filter([
            'code'   => $field->code,
            'label'  => $label,
            'path'   => $copied['path'] ?? null,
            'sha256' => $copied['sha256'] ?? null,
            'kind'   => $kind,
        ], fn ($value): bool => $value !== null);
    }

    /**
     * Type-aware formatting; a bare `(string)` cast mangles array (multiselect), currency-keyed (price) and boolean values.
     */
    private function formatValue(PassportTemplateFieldContract $field, mixed $value, string $channelCode): string
    {
        $attribute = $field->attribute;

        if (! $attribute instanceof AttributeContract) {
            return (string) $value;
        }

        if ($this->isRichText($field)) {
            return $this->sanitizeRichText((string) $value);
        }

        return match ($attribute->type) {
            'multiselect', 'checkbox' => implode(', ', $this->resolveOptionLabels($attribute, is_array($value) ? $value : explode(',', (string) $value))),
            'select'                  => $this->resolveOptionLabels($attribute, [(string) $value])[0] ?? (string) $value,
            'price'                   => (string) (is_array($value) ? ($value[$channelCode] ?? reset($value) ?: '') : $value),
            'boolean'                 => in_array(strtolower((string) $value), ['true', '1'], true) ? 'true' : 'false',
            'measurement'             => $this->formatMeasurement($value),
            default                   => is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value,
        };
    }

    /**
     * A field only counts as rich text when it is actually sourced from a WYSIWYG
     * attribute — a fixed value or a plain textarea never carries markup, so they
     * stay on the escaped-text path instead of being sent through the purifier.
     */
    private function isRichText(PassportTemplateFieldContract $field): bool
    {
        $attribute = $field->attribute;

        return $field->source_type === PassportFieldSource::Attribute
            && $attribute instanceof AttributeContract
            && $attribute->type === 'textarea'
            && (bool) $attribute->enable_wysiwyg;
    }

    /**
     * Purifies WYSIWYG content to the shared safe subset, then drops `<img>` tags:
     * the public passport CSP only allows same-origin and `data:` images, so an
     * image the editor embedded from another host would render as a broken
     * placeholder rather than the picture.
     */
    private function sanitizeRichText(string $html): string
    {
        $purified = (string) $this->purifyText($html);

        return preg_replace('/<img\b[^>]*>/i', '', $purified) ?? $purified;
    }

    /**
     * Strips the sanitized HTML back down to plain text for consumers that must not
     * receive markup (JSON-LD, exports): block-level tags become line breaks first,
     * so "paragraph, paragraph" does not collapse into one run-on sentence.
     */
    private function toPlainText(string $html): string
    {
        $withBreaks = preg_replace('/<(p|br|li|h[1-6]|tr|td|th)\b[^>]*>/i', "\n", $html) ?? $html;

        $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES);

        return trim(preg_replace('/[ \t]+/', ' ', preg_replace('/\n{2,}/', "\n", $text) ?? $text) ?? $text);
    }

    /**
     * Measurement values are stored as an amount/unit structure, so a bare cast
     * would raise "array to string conversion" and abort the publish.
     */
    private function formatMeasurement(mixed $value): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        $amount = $value['amount'] ?? $value['value'] ?? null;

        if ($amount === null || $amount === '') {
            return '';
        }

        $unit = $value['symbol'] ?? $value['unit'] ?? '';

        return trim($amount.' '.$unit);
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function resolveOptionLabels(AttributeContract $attribute, array $codes): array
    {
        $labelsByCodeAndLocale = [];

        foreach ($attribute->options as $option) {
            foreach ($option->translations as $translation) {
                $labelsByCodeAndLocale[(string) $option->code][$translation->locale] = $translation->label;
            }
        }

        $locale = app()->getLocale();

        return array_map(
            fn (string $code): string => $labelsByCodeAndLocale[$code][$locale] ?? $code,
            array_map('strval', $codes),
        );
    }

    /**
     * Copies the file from the catalog default disk to a content-addressed location on the asset disk,
     * stamping the final path and the file's digest into the payload.
     *
     * The digest is part of the path on purpose. A re-issued file lands beside the previous one instead
     * of being skipped as "already there", so the payload changes, the checksum changes and Publisher
     * mints a new version, while every sealed version keeps pointing at the exact bytes it attested.
     * The basename stays the field code, so the download filename is unchanged. An object already at the
     * target path holds these exact bytes, so it is never written twice.
     *
     * The source is read once into a spool, and both the digest and the written bytes come from that
     * spool, so they describe the same snapshot even if the source changes meanwhile; memory stays flat
     * whatever the file size. Returns null, so the document gets no servable path, when the source is
     * missing or unreadable or the write fails.
     *
     * Must run at build time: PublicationVersion::payload is immutable once the version row exists, so no path can be rewritten later.
     *
     * @return array{path: string, sha256: string}|null
     */
    private function copyToAssetDisk(string $uuid, string $localeCode, string $fieldCode, string $sourcePath): ?array
    {
        $source = Storage::disk(config('filesystems.default'));

        if (! $source->exists($sourcePath)) {
            return null;
        }

        $spool = $this->spool($source, $sourcePath);

        if ($spool === null) {
            return null;
        }

        try {
            $context = hash_init('sha256');

            hash_update_stream($context, $spool);

            $digest = hash_final($context);

            $extension = pathinfo($sourcePath, PATHINFO_EXTENSION);

            $targetPath = "publication/{$uuid}/{$localeCode}/{$digest}/{$fieldCode}".($extension !== '' ? ".{$extension}" : '');

            $target = Storage::disk(config('publication.asset_disk'));

            if (! $target->exists($targetPath)
                && (! rewind($spool) || $target->writeStream($targetPath, $spool) === false)) {
                return null;
            }

            return ['path' => $targetPath, 'sha256' => $digest];
        } finally {
            if (is_resource($spool)) {
                fclose($spool);
            }
        }
    }

    /**
     * Reads the file once into a rewound local spool (memory up to SPOOL_MEMORY_BYTES, a temp file beyond).
     * Null when the file cannot be read.
     *
     * @return resource|null
     */
    private function spool(Filesystem $disk, string $path)
    {
        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            return null;
        }

        $spool = fopen('php://temp/maxmemory:'.self::SPOOL_MEMORY_BYTES, 'w+b');

        try {
            $copied = $spool !== false
                && stream_copy_to_stream($stream, $spool) !== false
                && rewind($spool);
        } finally {
            fclose($stream);
        }

        if (! $copied) {
            if (is_resource($spool)) {
                fclose($spool);
            }

            return null;
        }

        return $spool;
    }
}
