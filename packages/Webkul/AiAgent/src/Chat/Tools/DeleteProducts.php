<?php

namespace Webkul\AiAgent\Chat\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Concerns\ChecksPermission;
use Webkul\AiAgent\Chat\Contracts\PimTool;
use Webkul\AiAgent\Chat\ToolConfirmation;
use Webkul\Product\Repositories\ProductRepository;

class DeleteProducts implements PimTool
{
    public function register(ChatContext $context): Tool
    {
        return new class($context) extends ContextualTool
        {
            use ChecksPermission;

            public function name(): string
            {
                return 'delete_products';
            }

            public function description(): string
            {
                return 'Delete products by SKU. The first call never deletes: it returns the SKUs awaiting the user. List them, ask "Shall I proceed?", and call again with the same SKUs after the user answers yes.';
            }

            public function schema(JsonSchema $schema): array
            {
                return [
                    'skus' => $schema->string()->description('Comma-separated list of product SKUs to delete'),
                ];
            }

            public function handle(Request $request): string
            {
                if ($denied = $this->denyUnlessAllowed($this->context, 'catalog.products.delete')) {
                    return $denied;
                }

                $skus = $request->string('skus')->toString();

                $skuList = array_map(trim(...), explode(',', $skus));

                if ($denied = $this->denyMultiProductUnlessAllowed($this->context, $skuList, 'catalog.products.mass_delete')) {
                    return $denied;
                }

                if (count($skuList) > 20) {
                    return json_encode(['error' => trans('ai-agent::app.common.bulk-delete-limit')]);
                }

                $confirmation = resolve(ToolConfirmation::class);

                if (! $confirmation->consume($this->context, $this->name(), $skuList)) {
                    $confirmation->propose($this->context, $this->name(), $skuList);

                    return json_encode([
                        'error'                 => 'Nothing was deleted. List these SKUs to the user, ask "Shall I proceed?", and call delete_products again with the same SKUs after the user answers yes.',
                        'awaiting_confirmation' => $skuList,
                    ]);
                }

                $deleted = 0;
                $errors = [];

                $repo = resolve(ProductRepository::class);

                foreach ($skuList as $sku) {
                    $product = $repo->findOneByField('sku', $sku);

                    if (! $product) {
                        $errors[] = "SKU not found: {$sku}";

                        continue;
                    }

                    $repo->delete($product->id);
                    $deleted++;
                }

                return json_encode([
                    'result' => [
                        'deleted' => $deleted,
                        'skus'    => implode(', ', $skuList),
                        'errors'  => $errors === [] ? null : $errors,
                    ],
                ]);
            }
        };
    }
}
