<?php

namespace Webkul\CalculatedAttribute\Tests\Support;

use Webkul\CalculatedAttribute\Services\AttributeRegistry;

/**
 * An AttributeRegistry backed by a literal array instead of the database.
 *
 * Formula evaluation has nothing to do with persistence, so the tests that
 * exercise the language itself should not need a schema, a seeded catalogue or
 * a transaction to run.
 */
class InMemoryAttributeRegistry extends AttributeRegistry
{
    /**
     * Create the registry from literal attribute definitions.
     *
     * @param  array<string, array{type?: string, formula?: string|null, per_locale?: bool, per_channel?: bool}>  $definitions
     */
    public function __construct(array $definitions = [])
    {
        $this->attributes = [];

        foreach ($definitions as $code => $definition) {
            $this->define($code, $definition);
        }
    }

    /**
     * Replace one definition, for tests that mutate the graph mid-scenario.
     *
     * @param  array{type?: string, formula?: string|null, per_locale?: bool, per_channel?: bool}  $definition
     */
    public function define(string $code, array $definition): self
    {
        $this->attributes[$code] = [
            'type'        => $definition['type'] ?? 'text',
            'formula'     => $definition['formula'] ?? null,
            'per_locale'  => $definition['per_locale'] ?? false,
            'per_channel' => $definition['per_channel'] ?? false,
        ];

        $this->hasCalculated = null;
        unset($this->missing[$code]);

        $this->version++;

        return $this;
    }

    /**
     * The array is the source, so there is nothing to reload — but the version
     * still moves, so anything caching against the snapshot lets go.
     */
    public function flush(): void
    {
        $this->hasCalculated = null;

        $this->version++;
    }

    /**
     * Mark codes outside the literal definitions as missing; there is no table to look them up in.
     *
     * @param  array<int, string>  $codes
     */
    protected function load(array $codes): void
    {
        foreach ($codes as $code) {
            if (! isset($this->attributes[$code])) {
                $this->missing[$code] = true;
            }
        }
    }
}
