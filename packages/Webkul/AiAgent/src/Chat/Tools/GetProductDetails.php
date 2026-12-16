<?php

namespace Webkul\AiAgent\Chat\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Concerns\ChecksPermission;
use Webkul\AiAgent\Chat\Contracts\PimTool;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Templates\TemplateParser;
use Webkul\Product\Type\AbstractType;

class GetProductDetails implements PimTool
{
    public function __construct(
        protected ProductRepository $productRepository,
    ) {}

    public function register(ChatContext $context): Tool
    {
        return new class($context, $this->productRepository) extends ContextualTool
        {
            use ChecksPermission;

            public function __construct(
                ChatContext $context,
                protected ProductRepository $productRepository,
            ) {
                parent::__construct($context);
            }

            public function name(): string
            {
                return 'get_product_details';
            }

            public function description(): string
            {
                return 'Get full product details by SKU or ID. Values show rendered template output; template_sources lists the fields that hold a template with their source, so edit that source instead of the rendered text.';
            }

            public function schema(JsonSchema $schema): array
            {
                return [
                    'sku'        => $schema->string()->description('Product SKU (preferred)'),
                    'product_id' => $schema->integer()->description('Product ID (alternative to SKU)'),
                ];
            }

            public function handle(Request $request): string
            {
                if ($denied = $this->denyUnlessAllowed($this->context, 'catalog.products')) {
                    return $denied;
                }

                $sku = $request->string('sku')->toString() ?: null;
                $productId = $request->has('product_id') ? $request->integer('product_id') : null;

                $product = null;

                if ($sku) {
                    $product = $this->productRepository->findRowBySku($sku);
                } elseif ($productId) {
                    $product = DB::table('products')->where('id', $productId)->first();
                }

                if (! $product) {
                    return json_encode(['error' => 'Product not found']);
                }

                $values = json_decode((string) $product->values, true) ?? [];
                $family = DB::table('attribute_families')
                    ->where('id', $product->attribute_family_id)
                    ->value('code');

                $details = [
                    'id'     => $product->id,
                    'sku'    => $product->sku,
                    'type'   => $product->type,
                    'status' => $product->status ? 'active' : 'inactive',
                    'family' => $family,
                    'values' => resolve(ProductValuesRenderer::class)->renderOwnRows([$product], $this->context->channel, $this->context->locale)[$product->id] ?? $values,
                ];

                $templateSources = $this->templateSources($values);

                if ($templateSources !== []) {
                    $details['template_sources'] = $templateSources;
                }

                return json_encode($details);
            }

            protected function templateSources(array $values): array
            {
                $templateParser = resolve(TemplateParser::class);

                $sources = collect(Arr::dot($values))->filter(fn (mixed $value): bool => $templateParser->containsTemplate($value));

                $codes = $sources
                    ->map(fn (mixed $value, int|string $path): ?string => $this->attributeCodeOf((string) $path))
                    ->reject(fn (?string $code): bool => $code === null);

                if ($codes->isEmpty()) {
                    return [];
                }

                $attributes = resolve(AttributeService::class)->findByCodes($codes->unique()->values()->all()) ?? [];

                return $sources
                    ->only($codes->filter(fn (string $code): bool => isset($attributes[$code]) && $attributes[$code]->canHoldTemplate())->keys())
                    ->all();
            }

            protected function attributeCodeOf(string $path): ?string
            {
                $segments = explode('.', $path);

                $depth = match ($segments[0]) {
                    AbstractType::COMMON_VALUES_KEY                                    => 1,
                    AbstractType::LOCALE_VALUES_KEY, AbstractType::CHANNEL_VALUES_KEY  => 2,
                    AbstractType::CHANNEL_LOCALE_VALUES_KEY                            => 3,
                    default                                                            => null,
                };

                return $depth !== null && count($segments) === $depth + 1 ? $segments[$depth] : null;
            }
        };
    }
}
