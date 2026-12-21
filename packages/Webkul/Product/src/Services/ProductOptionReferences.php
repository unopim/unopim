<?php

namespace Webkul\Product\Services;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Product\Exceptions\ProductOptionInUseException;
use Webkul\Product\Type\AbstractType;

/**
 * Product and variant rows use the same four JSON scopes. Values can contain
 * scalar codes or legacy IDs, comma-separated tokens, or lists. A select
 * normally stores one token, but the input validator also accepts comma lists.
 */
class ProductOptionReferences
{
    private const TYPES = [
        Attribute::SELECT_FIELD_TYPE,
        Attribute::MULTISELECT_FIELD_TYPE,
        Attribute::CHECKBOX_FIELD_TYPE,
    ];

    /**
     * Call after locking the attribute, on the same connection as the deletion.
     *
     * The locking read sees assignments committed while waiting for the attribute
     * lock, even if the caller has already opened a MySQL read snapshot.
     * SQL prefilters ordinary attribute codes. Structured token matching decides usage.
     */
    public function ensureUnused(AttributeOption $option): void
    {
        $attribute = $option->attribute;

        if (! $attribute || ! in_array($attribute->type, self::TYPES, true)) {
            return;
        }

        $connection = $option->getConnection();
        $products = $connection->table('products')
            ->select('id', 'values')
            ->whereNotNull('values')
            ->sharedLock();

        if (preg_match('/\A[a-zA-Z0-9_]+\z/', $attribute->code)) {
            $column = $connection->getQueryGrammar()->wrap('values');
            $type = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true) ? 'CHAR' : 'TEXT';
            $key = str_replace('_', '!_', $attribute->code);

            $products->whereRaw("CAST({$column} AS {$type}) LIKE ? ESCAPE '!'", ['%"'.$key.'"%']);
        }

        foreach ($products->lazyById() as $product) {
            $references = $this->references($this->decode($product->values), [$attribute->code => $attribute]);
            $tokens = $references[$attribute->code] ?? [];

            if (in_array((string) $option->id, $tokens, true) || in_array($option->code, $tokens, true)) {
                throw new ProductOptionInUseException;
            }
        }
    }

    /**
     * Serialize option deletion and product writes on the attribute rows.
     *
     * @param  list<array{id: int|null, values: array|string|null}>  $products
     */
    public function write(Connection $connection, array $products, callable $persist): mixed
    {
        $scopesByProduct = [];
        $codes = [];

        foreach ($products as $index => $product) {
            foreach ($this->scopes($this->decode($product['values'])) as $scope) {
                $scopesByProduct[$index][] = $scope;
                $codes += array_fill_keys(array_keys($scope), true);
            }
        }

        if ($codes === []) {
            return $persist();
        }

        $attributes = Attribute::on($connection->getName())
            ->whereIn('code', array_map(strval(...), array_keys($codes)))
            ->whereIn('type', self::TYPES)
            ->pluck('id', 'code');

        $referencesByProduct = [];
        $requested = [];

        foreach ($scopesByProduct as $index => $scopes) {
            $references = $this->referencesInScopes($scopes, $attributes->all());
            $referencesByProduct[$index] = $references;

            foreach ($references as $code => $tokens) {
                foreach ($tokens as $token) {
                    $requested[$code][$token] = true;
                }
            }
        }

        if ($requested === []) {
            return $persist();
        }

        $attributes = $attributes->only(array_keys($requested));

        return $connection->transaction(function () use ($connection, $attributes, $requested, $referencesByProduct, $products, $persist): mixed {
            $connection->table('attributes')
                ->whereIntegerInRaw('id', $attributes->values()->all())
                ->orderBy('id')
                ->sharedLock()
                ->pluck('id');

            $missing = $this->missingOptionValues($connection, $attributes, $requested);
            $this->rejectNewMissingValues($connection, $missing, $referencesByProduct, $products);

            return $persist();
        });
    }

    private function missingOptionValues(Connection $connection, Collection $attributes, array $requested): array
    {
        $tokens = [];

        foreach ($requested as $values) {
            $tokens += $values;
        }

        $known = [];
        $attributeIds = $attributes->values()->all();

        foreach (array_chunk(array_map(strval(...), array_keys($tokens)), 1000) as $chunk) {
            $ids = $this->optionIds($chunk);
            $current = $connection->table('attribute_options')
                ->whereIntegerInRaw('attribute_id', $attributeIds)
                ->where(function (Builder $query) use ($chunk, $ids): void {
                    $query->whereIn('code', $chunk)->orWhereIntegerInRaw('id', $ids);
                })
                ->sharedLock()
                ->get(['attribute_id', 'code', 'id']);

            foreach ($current as $option) {
                $known[$option->attribute_id][$option->code] = true;
                $known[$option->attribute_id][$option->id] = true;
            }
        }

        $missing = [];

        foreach ($attributes as $code => $id) {
            $values = array_diff_key($requested[$code], $known[$id] ?? []);

            if ($values !== []) {
                $missing[$code] = $values;
            }
        }

        return $missing;
    }

    /**
     * Preserve missing values already stored on the same product. Read the
     * current row under lock so a stale snapshot cannot restore an assignment.
     */
    private function rejectNewMissingValues(Connection $connection, array $missing, array $referencesByProduct, array $products): void
    {
        if ($missing === []) {
            return;
        }

        $unresolved = [];
        $productIds = [];

        foreach ($referencesByProduct as $index => $references) {
            foreach (array_intersect_key($references, $missing) as $code => $tokens) {
                $values = array_intersect_key(array_fill_keys($tokens, true), $missing[$code]);

                if ($values !== []) {
                    $unresolved[$index][$code] = $values;

                    if ($products[$index]['id'] !== null) {
                        $productIds[$products[$index]['id']] = $products[$index]['id'];
                    }
                }
            }
        }

        $stored = $productIds === []
            ? []
            : $connection->table('products')
                ->whereIntegerInRaw('id', array_values($productIds))
                ->orderBy('id')
                ->sharedLock()
                ->pluck('values', 'id')
                ->all();

        foreach ($unresolved as $index => $references) {
            $id = $products[$index]['id'];
            $legacy = $id === null ? [] : $this->references($this->decode($stored[$id] ?? null), $references);

            foreach ($references as $code => $values) {
                $introduced = array_diff_key($values, array_fill_keys($legacy[$code] ?? [], true));

                if ($introduced !== []) {
                    throw ValidationException::withMessages([
                        $code => trans('core::validation.field-option-not-found', [
                            'attribute'     => $code,
                            'invalid_codes' => implode(',', array_keys($introduced)),
                        ]),
                    ]);
                }
            }
        }
    }

    private function optionIds(array $tokens): array
    {
        return array_filter($tokens, fn (string $token): bool => ctype_digit($token) && (string) (int) $token === $token);
    }

    private function references(array $values, array $attributes): array
    {
        return $this->referencesInScopes($this->scopes($values), $attributes);
    }

    private function referencesInScopes(iterable $scopes, array $attributes): array
    {
        $references = [];

        foreach ($scopes as $scope) {
            foreach (array_intersect_key($scope, $attributes) as $code => $value) {
                $items = is_string($value) ? explode(',', $value) : (array) $value;

                foreach ($items as $item) {
                    if ((is_int($item) || is_string($item)) && trim((string) $item) !== '') {
                        $references[$code][] = trim((string) $item);
                    }
                }
            }
        }

        return $references;
    }

    private function scopes(array $values): iterable
    {
        yield (array) ($values[AbstractType::COMMON_VALUES_KEY] ?? []);

        foreach ([AbstractType::CHANNEL_VALUES_KEY, AbstractType::LOCALE_VALUES_KEY] as $key) {
            foreach ((array) ($values[$key] ?? []) as $scope) {
                yield (array) $scope;
            }
        }

        foreach ((array) ($values[AbstractType::CHANNEL_LOCALE_VALUES_KEY] ?? []) as $channel) {
            foreach ((array) $channel as $scope) {
                yield (array) $scope;
            }
        }
    }

    private function decode(array|string|null $values): array
    {
        return is_array($values) ? $values : (array) json_decode($values ?? 'null', true);
    }
}
