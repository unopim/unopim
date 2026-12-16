<?php

namespace Webkul\AiAgent\Chat\Tools;

use Laravel\Ai\Contracts\Tool;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Concerns\ChecksPermission;
use Webkul\AiAgent\Chat\Contracts\PimTool;
use Webkul\Product\Repositories\ProductRepository;

abstract class ProductTool implements PimTool, Tool
{
    use ChecksPermission;

    protected ChatContext $context;

    public function __construct(protected ProductRepository $productRepository) {}

    /**
     * Each registered tool keeps the context of the chat that registered it.
     */
    final public function register(ChatContext $context): Tool
    {
        $tool = clone $this;
        $tool->context = $context;

        return $tool;
    }
}
