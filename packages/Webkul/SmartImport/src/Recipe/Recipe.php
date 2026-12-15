<?php

namespace Webkul\SmartImport\Recipe;

final readonly class Recipe
{
    public const int VERSION = 1;

    /**
     * Built only by RecipeFactory, which validates the definition.
     *
     * @param  list<array<string, mixed>>  $steps
     * @param  list<array{from: string, to: string, locale?: string|null, channel?: string|null, currency?: string|null, transforms?: list<array<string, mixed>>}>  $targets
     * @param  array<string, array<string, string>>  $values  Source value to option code, by target
     * @param  array<string, mixed>  $defaults
     * @param  array{sheet?: string|null, header_row?: int|null}  $source
     * @param  array{axes?: list<string>}  $variants  Attributes telling variants of one product apart
     * @param  array{include_warnings?: bool, fill_group?: bool, only?: string|null, media?: bool}  $options  "media" false leaves images and files out
     */
    public function __construct(
        public array $targets,
        public array $steps = [],
        public array $values = [],
        public array $defaults = [],
        public array $source = [],
        public array $variants = [],
        public array $options = [],
    ) {}

    /**
     * Return the versioned definition stored with a run or saved mapping.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['version' => self::VERSION, ...get_object_vars($this)];
    }
}
