<?php

namespace Webkul\Product\Contracts;

interface ProductValuesRenderer
{
    public const int MAX_READ_RENDERED_BYTES = 8_000_000;

    /**
     * Render the template sources visible in the channel and locale, defaulting to the default channel and its default locale.
     */
    public function renderScope(array $values, ?string $channel = null, ?string $locale = null, int &$remainingBytes = PHP_INT_MAX): array;

    /**
     * Render the template sources of every scope, filling the channel or locale a scope does not carry from the given ones.
     */
    public function renderAllScopes(array $values, ?string $channel = null, ?string $locale = null, int &$remainingBytes = PHP_INT_MAX): array;

    /**
     * Render the own template sources visible in the channel and locale against the resolved values, keeping only the own keys.
     *
     * @param  int|null  $remainingBytes  Null starts a new batch budget; pass the same variable to later calls to spend one budget across them.
     */
    public function renderOwnScope(array $ownValues, array $resolvedValues, ?string $channel = null, ?string $locale = null, ?int &$remainingBytes = null): array;

    /**
     * Render every scope of each row (id, parent_id, values) with its inherited values, filling the channel or locale a scope does not carry from the given ones, keyed by row id.
     *
     * @param  iterable<array{id: int, parent_id: ?int, values: array|string}|object>  $rows
     * @param  int|null  $remainingBytes  Null starts a new batch budget; pass the same variable to later calls to spend one budget across them.
     * @return array<int, array<string, mixed>>
     */
    public function renderRows(iterable $rows, ?string $channel = null, ?string $locale = null, ?int &$remainingBytes = null): array;

    /**
     * Render the template sources of each row (id, parent_id, values) with its inherited values in the given channel and locale, keeping only the row's own keys, keyed by row id.
     *
     * @param  iterable<array{id: int, parent_id: ?int, values: array|string}|object>  $rows
     * @param  int|null  $remainingBytes  Null starts a new batch budget; pass the same variable to later calls to spend one budget across them.
     * @return array<int, array<string, mixed>>
     */
    public function renderOwnRows(iterable $rows, ?string $channel = null, ?string $locale = null, ?int &$remainingBytes = null): array;

    /**
     * Load the option labels the templates in each values array print, one query per attribute, so rendering them one by one runs no query per row.
     *
     * @param  array<array-key, array<string, mixed>|null>  $valuesList
     */
    public function preloadOptionLabels(array $valuesList): void;
}
