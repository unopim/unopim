<?php

namespace Webkul\SmartImport\Recipe;

use Webkul\SmartImport\Contracts\CellTransform;
use Webkul\SmartImport\Contracts\RowStep;
use Webkul\SmartImport\Exceptions\InvalidRecipeException;

class OperationRegistry
{
    /**
     * Resolve a registered cell transform.
     *
     * @throws InvalidRecipeException
     */
    public function transform(string $name): CellTransform
    {
        $transform = $this->resolve('transforms', $name);

        return $transform instanceof CellTransform ? $transform : throw $this->unknown($name);
    }

    /**
     * Resolve a registered row step.
     *
     * @throws InvalidRecipeException
     */
    public function step(string $name): RowStep
    {
        $step = $this->resolve('steps', $name);

        return $step instanceof RowStep ? $step : throw $this->unknown($name);
    }

    protected function resolve(string $kind, string $name): ?object
    {
        $class = config("smart_import.{$kind}", [])[$name] ?? null;

        return $class === null ? null : resolve($class);
    }

    protected function unknown(string $name): InvalidRecipeException
    {
        return new InvalidRecipeException(trans('smart-import::app.errors.unknown-operation', ['operation' => $name]));
    }
}
