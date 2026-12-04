<?php

namespace Webkul\MagicAI\Services\Prompt;

class Prompt
{
    protected $typeInstance;

    public function getPrompt(string $prompt, int $resourceId, string $resourceType)
    {
        $typeInstance = $this->getTypeInstance($resourceType);

        return $typeInstance ? $this->getTypeInstance($resourceType)->updatePrompt($prompt, $resourceId) : $prompt;
    }

    /**
     * Replace the prompt placeholders with the stored values, keeping product template sources.
     */
    public function getSourcePrompt(string $prompt, int $resourceId, string $resourceType): string
    {
        $typeInstance = $this->getTypeInstance($resourceType);

        if ($typeInstance instanceof ProductPrompt) {
            return $typeInstance->updateSourcePrompt($prompt, $resourceId);
        }

        return $this->getPrompt($prompt, $resourceId, $resourceType);
    }

    public function getTypeInstance($resourceType)
    {
        if ($resourceType === 'product') {
            $this->typeInstance = ProductPrompt::getInstance();
        }

        if ($resourceType === 'category') {
            $this->typeInstance = CategoryPrompt::getInstance();
        }

        return $this->typeInstance;
    }
}
