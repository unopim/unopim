<?php

namespace Webkul\MagicAI\Services\Prompt;

use Illuminate\Support\Str;

abstract class AbstractPrompt
{
    abstract protected function updatePrompt(string $prompt, int $resourceId);

    // Implement the searchStringWithAt method
    protected function searchStringWithAt($string)
    {
        return Str::matchAll('/@\w+/', $string)->toArray();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function getValue(array $values, string $key)
    {
        return $values[$key] ?? '';
    }
}
