<?php

namespace Webkul\SmartImport\Exceptions;

class RunFailureException extends \RuntimeException
{
    /**
     * Keep the translation key so each admin reads the failure in their own language.
     *
     * @param  array<string, mixed>  $replace
     */
    public function __construct(
        public readonly string $key,
        public readonly array $replace = []
    ) {
        parent::__construct(trans($key, $replace));
    }
}
