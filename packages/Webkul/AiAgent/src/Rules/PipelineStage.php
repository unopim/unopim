<?php

namespace Webkul\AiAgent\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Webkul\AiAgent\Contracts\PipelineStageContract;

class PipelineStage implements ValidationRule
{
    /**
     * Determine whether the value names a class implementing the pipeline stage contract.
     */
    public static function isStage(mixed $value): bool
    {
        return is_string($value) && is_subclass_of($value, PipelineStageContract::class);
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isStage($value)) {
            $fail(trans('ai-agent::app.common.invalid-data'));
        }
    }
}
