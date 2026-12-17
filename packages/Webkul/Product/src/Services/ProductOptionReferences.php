<?php

namespace Webkul\Product\Services;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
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

            if (array_intersect($references[$attribute->code] ?? [], [(string) $option->id, $option->code])) {
                throw new ConflictHttpException(trans('admin::app.catalog.attribute-options.in-use'));
            }
        }
    }

    /**
     * Serialize option deletion and product writes on the attribute rows. A
     * deleted option leaves its code and legacy ID behind for stale requests.
     *
     * @param  list<array|string|null>  $productValues
     */
    public function write(Connection $connection, array $productValues, callable $persist): mixed
    {
        $scopes = [];
        $codes = [];

        foreach ($productValues as $values) {
            foreach ($this->scopes($this->decode($values)) as $scope) {
                $scopes[] = $scope;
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

        $references = $this->referencesInScopes($scopes, $attributes->all());

        if ($references === []) {
            return $persist();
        }

        $attributes = $attributes->only(array_keys($references));

        return $connection->transaction(function () use ($connection, $attributes, $references, $persist) {
            $connection->table('attributes')
                ->whereIntegerInRaw('id', $attributes->values()->all())
                ->orderBy('id')
                ->sharedLock()
                ->pluck('id');

            $this->rejectDeletedValues($connection, $attributes, $references);

            return $persist();
        });
    }

    public function recordDeletion(AttributeOption $option): void
    {
        $option->getConnection()->table('deleted_attribute_option_values')->upsert([[
            'option_id'    => $option->id,
            'attribute_id' => $option->attribute_id,
            'code'         => $option->code,
        ]], ['option_id'], ['attribute_id', 'code']);
    }

    /**
     * A code may be recreated after deletion. A current option with the same
     * code or ID can still be assigned, and older orphan values are preserved.
     */
    private function rejectDeletedValues(Connection $connection, Collection $attributes, array $references): void
    {
        $tokens = array_values(array_unique(array_merge(...array_values($references))));
        $ids = $this->optionIds($tokens);
        $deleted = $connection->table('deleted_attribute_option_values')
            ->whereIntegerInRaw('attribute_id', $attributes->values()->all())
            ->where(fn ($query) => $query->whereIn('code', $tokens)->orWhereIntegerInRaw('option_id', $ids))
            ->sharedLock()
            ->get()
            ->groupBy('attribute_id');

        foreach ($attributes as $code => $id) {
            $options = $deleted->get($id, collect());
            $removed = array_intersect($references[$code], [...$options->pluck('code'), ...$options->pluck('option_id')]);

            if ($removed === []) {
                continue;
            }

            $ids = $this->optionIds($removed);

            $current = $connection->table('attribute_options')
                ->where('attribute_id', $id)
                ->where(fn ($query) => $query->whereIn('code', $removed)->orWhereIntegerInRaw('id', $ids))
                ->sharedLock()
                ->get(['code', 'id']);

            $missing = array_diff($removed, $current->pluck('code')->all(), $current->pluck('id')->all());

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    $code => trans('core::validation.field-option-not-found', [
                        'attribute'     => $code,
                        'invalid_codes' => implode(',', array_unique($missing)),
                    ]),
                ]);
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
