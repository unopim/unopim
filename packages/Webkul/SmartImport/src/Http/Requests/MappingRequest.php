<?php

namespace Webkul\SmartImport\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\ScopedName;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Media\MediaStores;
use Webkul\SmartImport\Services\AttributeCreator;

class MappingRequest extends FormRequest
{
    /**
     * Choice for a column that is not imported.
     */
    public const string SKIP = '-';

    /**
     * Choice for a column that gets an attribute of its own.
     */
    public const string CREATE = '+';

    /**
     * Determine whether the admin may make this request.
     */
    public function authorize(): bool
    {
        return bouncer()->hasPermission('data_transfer.smart_imports.create')
            && (! ($this->boolean('create_attributes') || in_array(self::CREATE, (array) $this->input('columns'), true)) || AttributeCreator::isAllowed());
    }

    /**
     * "matched" holds the family and sheet the columns were listed for; "complete" is the last field
     * of the form, missing when PHP cut off a form with too many fields. "scopes.*.shown" marks a column
     * whose scope was on screen, so clearing it falls back to the settings instead of keeping the old one.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $channels = resolve(Catalog::class)->channels();

        return [
            'columns'           => ['required', 'array', 'max:2000'],
            'columns.*'         => ['nullable', 'string'],
            'matched.family'    => ['required', 'string'],
            'matched.sheet'     => ['nullable', 'string'],
            'sheet'             => ['nullable', 'string', 'max:255'],
            'family'            => ['required', 'string', 'exists:attribute_families,code'],
            'channel'           => ['required', 'string'],
            'locale'            => ['required', 'string'],
            'currency'          => ['nullable', 'string', Rule::in(array_merge([], ...array_values(array_column($channels, 'currencies'))))],
            'axes'              => ['nullable', 'string'],
            'fill_group'        => ['sometimes', 'boolean'],
            'create_attributes' => ['sometimes', 'boolean'],
            'only_existing'     => ['sometimes', 'boolean'],
            'import_media'      => ['sometimes', 'boolean'],
            'scopes'            => ['sometimes', 'array', 'max:2000'],
            'scopes.*'          => ['array'],
            'scopes.*.shown'    => ['sometimes', 'boolean'],
            'scopes.*.locale'   => ['nullable', 'string', Rule::in(array_merge([], ...array_values(array_column($channels, 'locales'))))],
            'scopes.*.channel'  => ['nullable', 'string', Rule::in(array_map(strval(...), array_keys($channels)))],
            'scopes.*.currency' => ['nullable', 'string', Rule::in(array_merge([], ...array_values(array_column($channels, 'currencies'))))],
            'complete'          => ['required'],
        ];
    }

    /**
     * Use translated mapping labels in validation errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'family'            => trans('smart-import::app.targets.attribute_family'),
            'channel'           => trans('smart-import::app.targets.channel'),
            'locale'            => trans('smart-import::app.targets.locale'),
            'currency'          => trans('smart-import::app.settings.currency'),
            'scopes.*.locale'   => trans('smart-import::app.targets.locale'),
            'scopes.*.channel'  => trans('smart-import::app.targets.channel'),
            'scopes.*.currency' => trans('smart-import::app.settings.currency'),
        ];
    }

    /**
     * Explain a missing form completion marker as a truncated mapping submission.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['complete.required' => trans('smart-import::app.errors.too-many-columns')];
    }

    /**
     * Check that the selected scopes and variant axes are compatible with the mapping.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->changesSheet()) {
                return;
            }

            $this->checkScope($validator);

            if (! $this->changesFamily()) {
                $this->checkColumns($validator);
            }
        }];
    }

    /**
     * Whether another sheet of the workbook was chosen.
     */
    public function changesSheet(): bool
    {
        return $this->filled('sheet') && $this->input('sheet') !== $this->input('matched.sheet');
    }

    /**
     * Whether another family was chosen.
     */
    public function changesFamily(): bool
    {
        return $this->input('family') !== $this->input('matched.family');
    }

    /**
     * Convert validated form selections to the options expected by the definition builder.
     *
     * @return array<string, mixed>
     */
    public function mapping(): array
    {
        return [
            ...$this->safe()->only(['sheet', 'family', 'channel', 'locale', 'currency']),
            'columns'           => $this->columns(),
            'axes'              => array_values(array_filter(explode(',', (string) $this->input('axes')))),
            'fill_group'        => $this->boolean('fill_group'),
            'create_attributes' => $this->boolean('create_attributes'),
            'only'              => $this->boolean('only_existing') ? 'existing' : null,
            'media'             => $this->boolean('import_media', true),
            'skipped_indexes'   => array_keys($this->input('columns'), self::SKIP, true),
            'create_indexes'    => array_keys($this->input('columns'), self::CREATE, true),
            'scopes'            => $this->scopes(),
        ];
    }

    /**
     * Scope chosen by position of the column, for columns whose scope was on screen; read once the rules passed.
     *
     * @return array<int, array{locale?: string, channel?: string, currency?: string}>
     */
    protected function scopes(): array
    {
        return array_map(
            fn (array $scope): array => array_filter(
                array_intersect_key($scope, array_flip(ScopedName::KINDS)),
                fn (?string $value): bool => (string) $value !== '',
            ),
            array_filter($this->array('scopes'), fn (mixed $scope): bool => is_array($scope) && filter_var($scope['shown'] ?? false, FILTER_VALIDATE_BOOLEAN)),
        );
    }

    /**
     * Target by position of the column.
     *
     * @return array<int, string|null>
     */
    protected function columns(): array
    {
        return array_map(
            fn (?string $target): ?string => in_array($target, [null, '', self::SKIP, self::CREATE], true) ? null : $target,
            $this->input('columns'),
        );
    }

    /**
     * Check the chosen targets exist and the SKU is mapped.
     */
    protected function checkColumns(Validator $validator): void
    {
        $targets = resolve(Targets::class);
        $chosen = array_filter($this->columns());

        $media = resolve(Catalog::class)->mediaAttributes();
        $stores = resolve(MediaStores::class);

        foreach ($chosen as $index => $target) {
            if (! $targets->exists($this->input('family'), $target)) {
                $validator->errors()->add("columns.{$index}", trans('smart-import::app.errors.unknown-target', ['target' => $target]));

                continue;
            }

            $store = isset($media[$target]) ? $stores->for((string) $media[$target]->type) : null;

            if ($store !== null && ! $store->isAllowed()) {
                $validator->errors()->add("columns.{$index}", trans('smart-import::app.errors.media-not-allowed', ['target' => $media[$target]->name ?: $target]));
            }
        }

        if (! in_array('sku', $chosen, true)) {
            $validator->errors()->add('columns', trans('smart-import::app.errors.sku-needed'));
        }
    }

    /**
     * Check the locale and scopes belong to the channel.
     */
    protected function checkScope(Validator $validator): void
    {
        $channels = resolve(Catalog::class)->channels();
        $channel = $channels[$this->input('channel')] ?? null;

        if ($channel === null || ! in_array($this->input('locale'), $channel['locales'], true)) {
            $validator->errors()->add('locale', trans('smart-import::app.errors.locale-not-in-channel'));
        }

        foreach ($this->scopes() as $index => $scope) {
            if (isset($scope['locale'], $scope['channel']) && ! in_array($scope['locale'], $channels[$scope['channel']]['locales'] ?? [], true)) {
                $validator->errors()->add("scopes.{$index}.locale", trans('smart-import::app.errors.locale-not-in-channel'));
            }
        }
    }
}
