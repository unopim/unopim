<?php

namespace Webkul\AiAgent\Support;

/**
 * The admin's custom agent instructions, as every AI path sends them.
 */
final class CustomInstructions
{
    public const int MAX_LENGTH = 4000;

    /**
     * The configured instructions without control characters, capped at MAX_LENGTH.
     */
    public static function fromConfig(): string
    {
        $instructions = trim((string) core()->getConfigData('general.magic_ai.agentic_pim.custom_instructions'));

        return mb_substr((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $instructions), 0, self::MAX_LENGTH, 'UTF-8');
    }
}
