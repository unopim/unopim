<?php

namespace Webkul\AiAgent\Support;

/**
 * The confidence score below which AI-generated product data is held for review.
 */
final class ConfidenceThreshold
{
    public const float DEFAULT = 0.7;

    /**
     * The configured threshold, or the default when it is unset or outside (0, 1].
     */
    public static function fromConfig(): float
    {
        $value = core()->getConfigData('general.magic_ai.agentic_pim.confidence_threshold');

        if (! is_numeric($value) || (float) $value <= 0 || (float) $value > 1) {
            return self::DEFAULT;
        }

        return (float) $value;
    }
}
