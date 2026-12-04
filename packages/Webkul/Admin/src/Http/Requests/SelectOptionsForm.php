<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
}
