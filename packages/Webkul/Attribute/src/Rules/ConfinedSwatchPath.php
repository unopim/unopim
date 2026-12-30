<?php

namespace Webkul\Attribute\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Webkul\Attribute\Enums\SwatchTypeEnum;
use Webkul\Attribute\Repositories\AttributeRepository;

/**
 * An image swatch is a comma-separated list of paths the repository later reads and deletes from the media disk,
 * so every path must sit inside the directory the swatch upload stores to; a colour has no separator.
 */
class ConfinedSwatchPath implements ValidationRule
{
    public const DIRECTORY = 'attribute_option';

    public function __construct(
        protected ?int $attributeId = null,
        protected ?string $swatchType = null,
    ) {}

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $isImage = $this->resolveSwatchType() === SwatchTypeEnum::IMAGE->value;

        foreach (array_filter(array_map('trim', explode(',', $value))) as $path) {
            if (! $isImage && ! preg_match('#[/\\\\]|\.\.#', $path)) {
                continue;
            }

            if (! self::isImagePath($path)) {
                $fail('core::validation.swatch-path-outside-directory')->translate(['attribute' => $attribute]);

                return;
            }
        }
    }

    /**
     * Keep swatch reads and writes inside the upload directory.
     */
    public static function isImagePath(string $path): bool
    {
        return str_starts_with($path, self::DIRECTORY.'/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }

    /**
     * Resolve the swatch type from the request, or from the stored attribute; an empty string means the type is known and none is set.
     */
    protected function resolveSwatchType(): ?string
    {
        if ($this->swatchType !== null || $this->attributeId === null) {
            return $this->swatchType;
        }

        return resolve(AttributeRepository::class)->find($this->attributeId)?->swatch_type;
    }
}
