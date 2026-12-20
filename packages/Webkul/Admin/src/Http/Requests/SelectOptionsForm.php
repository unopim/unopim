<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Repositories\CategoryFieldRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\LocaleRepository;

class SelectOptionsForm extends FormRequest
{
    /**
     * Hard ceiling on a page of options so a crafted `limit` cannot pull a whole
     * entity table in one request.
     */
    const MAX_PER_PAGE = 100;

    /**
     * Filter and identifier columns are used as SQL identifiers, so only plain
     * column names are accepted.
     */
    const COLUMN_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /**
     * Operators a filter may apply; `IN` takes an array value.
     */
    const FILTER_OPERATORS = ['=', '!=', '<>', '<', '>', '<=', '>=', 'like', 'not like', 'IN'];

    /**
     * Permissions that each grant read access to an entity's options. Holding
     * any one of them is enough.
     */
    const ENTITY_PERMISSIONS = [
        'attributes' => [
            'catalog.attributes',
            'catalog.families',
            'catalog.products',
            'data_transfer.export',
            'data_transfer.imports',
        ],
        'category_fields' => [
            'catalog.category_fields',
            'catalog.categories',
            'data_transfer.export',
            'data_transfer.imports',
        ],
        'channel' => [
            'settings.channels',
            'catalog.products',
            'data_transfer.export',
            'data_transfer.imports',
        ],
        'locale' => [
            'settings.locales',
            'settings.channels',
            'catalog.products',
            'data_transfer.export',
            'data_transfer.imports',
        ],
        'currency' => [
            'settings.currencies',
            'settings.channels',
            'catalog.products',
            'data_transfer.export',
            'data_transfer.imports',
        ],
    ];

    /**
     * Repository that serves each entity's options.
     */
    const ENTITY_REPOSITORIES = [
        'attributes'      => AttributeRepository::class,
        'category_fields' => CategoryFieldRepository::class,
        'channel'         => ChannelRepository::class,
        'locale'          => LocaleRepository::class,
        'currency'        => CurrencyRepository::class,
    ];

    /**
     * Validation rule a value must pass for each database column type. Types not
     * listed, such as text, are compared as strings.
     */
    const COLUMN_TYPE_RULES = [
        'tinyint'     => 'integer',
        'smallint'    => 'integer',
        'mediumint'   => 'integer',
        'int'         => 'integer',
        'integer'     => 'integer',
        'bigint'      => 'integer',
        'int2'        => 'integer',
        'int4'        => 'integer',
        'int8'        => 'integer',
        'decimal'     => 'numeric',
        'numeric'     => 'numeric',
        'float'       => 'numeric',
        'float4'      => 'numeric',
        'float8'      => 'numeric',
        'double'      => 'numeric',
        'real'        => 'numeric',
        'bool'        => 'boolean',
        'boolean'     => 'boolean',
        'date'        => 'date',
        'datetime'    => 'date',
        'timestamp'   => 'date',
        'timestamptz' => 'date',
    ];

    /**
     * Column types that cannot be filtered on at all.
     */
    const UNFILTERABLE_COLUMN_TYPES = ['json', 'jsonb'];

    /**
     * Allow the request only when the admin holds a permission for the requested entity.
     */
    public function authorize(): bool
    {
        $entityName = $this->input('entityName');

        foreach ($this->permissionsFor(is_string($entityName) ? $entityName : '') as $permission) {
            if (bouncer()->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the permissions that grant access to the given entity's options.
     *
     * @return array<int, string>
     */
    protected function permissionsFor(string $entityName): array
    {
        return static::ENTITY_PERMISSIONS[$entityName] ?? [];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entityName' => ['required', 'string', Rule::in(array_keys(self::ENTITY_PERMISSIONS))],
            'page'       => ['nullable', 'integer', 'min:1'],
            'limit'      => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'query'      => ['nullable', 'string', 'max:255'],
            'source'     => ['nullable', 'string', 'max:255'],

            'filters'                => ['nullable', 'array'],
            'filters.*'              => ['array'],
            'filters.*.column'       => ['nullable', 'string', 'regex:'.self::COLUMN_PATTERN],
            'filters.*.operator'     => ['nullable', 'string', Rule::in(self::FILTER_OPERATORS)],
            'filters.*.value'        => Rule::forEach(fn (mixed $value, string $attribute, mixed $data, mixed $filter): array => is_array($filter) && ($filter['operator'] ?? null) === 'IN' ? ['array'] : ['nullable']),
            'identifiers'            => ['nullable', 'array'],
            'identifiers.columnName' => ['nullable', 'string', 'regex:'.self::COLUMN_PATTERN],
            'identifiers.values'     => ['required_with:identifiers.columnName'],
        ];
    }

    /**
     * Check filter and identifier columns against the entity's table, so an
     * unknown column or a value of the wrong type is a validation error rather
     * than a database error.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || (! $this->filled('filters') && ! $this->filled('identifiers.columnName'))) {
                    return;
                }

                $columnTypes = $this->entityColumnTypes();

                foreach ((array) $this->input('filters', []) as $index => $filter) {
                    if (! is_array($filter) || ! isset($filter['column'], $filter['value'])) {
                        continue;
                    }

                    $this->validateColumn(
                        $validator,
                        $columnTypes,
                        $filter['column'],
                        Arr::wrap($filter['value']),
                        "filters.{$index}",
                        'column',
                        'value',
                        in_array($filter['operator'] ?? '=', ['like', 'not like'], true),
                    );
                }

                $identifiers = $this->input('identifiers');

                if (is_array($identifiers) && isset($identifiers['columnName'])) {
                    $this->validateColumn(
                        $validator,
                        $columnTypes,
                        $identifiers['columnName'],
                        Arr::wrap($identifiers['values'] ?? null),
                        'identifiers',
                        'columnName',
                        'values',
                    );
                }
            },
        ];
    }

    /**
     * Add an error when the column is not on the entity's table or a value does
     * not fit the column's type.
     *
     * @param  array<string, string>  $columnTypes
     * @param  array<int|string, mixed>  $values
     */
    protected function validateColumn(
        Validator $validator,
        array $columnTypes,
        string $column,
        array $values,
        string $prefix,
        string $columnKey,
        string $valueKey,
        bool $isPattern = false,
    ): void {
        $type = $columnTypes[$column] ?? null;

        if ($type === null || in_array($type, self::UNFILTERABLE_COLUMN_TYPES, true)) {
            $validator->errors()->add("{$prefix}.{$columnKey}", trans('validation.in', ['attribute' => "{$prefix}.{$columnKey}"]));

            return;
        }

        $rule = self::COLUMN_TYPE_RULES[$type] ?? null;

        if ($rule === null) {
            return;
        }

        if ($isPattern) {
            $validator->errors()->add("{$prefix}.{$valueKey}", trans("validation.{$rule}", ['attribute' => "{$prefix}.{$valueKey}"]));

            return;
        }

        foreach ($values as $value) {
            if (! $this->valueMatches($rule, $value)) {
                $validator->errors()->add("{$prefix}.{$valueKey}", trans("validation.{$rule}", ['attribute' => "{$prefix}.{$valueKey}"]));

                return;
            }
        }
    }

    /**
     * Determine whether a value fits the given type rule.
     */
    protected function valueMatches(string $rule, mixed $value): bool
    {
        if (! is_scalar($value)) {
            return false;
        }

        return match ($rule) {
            'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false,
            'numeric' => is_numeric($value),
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true),
            'date'    => is_string($value) && strtotime($value) !== false,
            default   => true,
        };
    }

    /**
     * Get the entity table's columns keyed by name with their lower-case type.
     *
     * @return array<string, string>
     */
    protected function entityColumnTypes(): array
    {
        $table = app(self::ENTITY_REPOSITORIES[$this->input('entityName')])->getModel()->getTable();

        return collect(Schema::getColumns($table))
            ->mapWithKeys(fn (array $column): array => [$column['name'] => strtolower($column['type_name'])])
            ->all();
    }
}
