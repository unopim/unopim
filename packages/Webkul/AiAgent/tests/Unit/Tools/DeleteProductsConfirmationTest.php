<?php

use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Tools\DeleteProducts;
use Webkul\Product\Models\Product;

/**
 * Run delete_products in the given chat turn and decode its JSON answer.
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function runDeleteProductsTurn(ChatContext $context, array $arguments): array
{
    return json_decode(app(DeleteProducts::class)->register($context)->handle(new Request($arguments)), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Build a chat context for an admin allowed to delete several products at once.
 */
function deleteProductsAdminContext(): ChatContext
{
    return aiAgentToolContext(['catalog', 'catalog.products', 'catalog.products.delete', 'catalog.products.mass_delete']);
}

/**
 * Count the products that still exist among the given SKUs.
 *
 * @param  array<int, string>  $skus
 */
function remainingProducts(array $skus): int
{
    return Product::whereIn('sku', $skus)->count();
}

/**
 * Create two simple products and return their SKUs.
 *
 * @return array<int, string>
 */
function deletableProductSkus(): array
{
    return Product::factory()->simple()->count(2)->create()->pluck('sku')->all();
}

describe('delete_products server-side confirmation', function (): void {
    it('only proposes the deletion on the first call, even when the model claims the user confirmed', function (): void {
        $skus = deletableProductSkus();

        $result = runDeleteProductsTurn(
            aiAgentToolTurn(deleteProductsAdminContext(), 'Yes, delete them', (string) Str::uuid()),
            ['skus' => implode(',', $skus), 'confirmed' => true],
        );

        expect($result['awaiting_confirmation'] ?? null)->toBe($skus)
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('deletes once the admin answers yes in a later turn', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid()), ['skus' => implode(',', array_reverse($skus))]);

        expect($result['result']['deleted'] ?? null)->toBe(2)
            ->and(remainingProducts($skus))->toBe(0);
    });

    it('refuses a repeated call within the turn that proposed the deletion', function (): void {
        $context = aiAgentToolTurn(deleteProductsAdminContext(), 'Yes, delete them', (string) Str::uuid());
        $skus = deletableProductSkus();

        runDeleteProductsTurn($context, ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn($context, ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('refuses when the admin answers the proposal with anything but yes', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'No, cancel', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('refuses a reply that only starts with an approval word', function (string $reply): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, $reply, (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    })->with([
        'ok followed by another request'  => 'ok now set the price to 10',
        'sure followed by a question'     => 'sure, what about the images?',
        'yes followed by a different ask' => 'yes but first show me their prices',
    ]);

    it('deletes on a short approval reply', function (string $reply): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, $reply, (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result['result']['deleted'] ?? null)->toBe(2)
            ->and(remainingProducts($skus))->toBe(0);
    })->with([
        'chat widget confirm button' => 'Yes, proceed',
        'bare yes'                   => 'yes',
        'yes please'                 => 'Yes please!',
        'ok go ahead'                => 'ok, go ahead',
        'yes delete them'            => 'yes, delete them',
    ]);

    it('drops the pending deletion when the admin declines it', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);
        runDeleteProductsTurn(aiAgentToolTurn($context, 'No, cancel', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('still proposes a deletion whose first message starts with a negative word', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, "Don't keep these two products, delete them", (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result['result']['deleted'] ?? null)->toBe(2)
            ->and(remainingProducts($skus))->toBe(0);
    });

    it('refuses a yes that answers a different set of skus', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete the first product', (string) Str::uuid()), ['skus' => $skus[0]]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('refuses a yes given in another conversation', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid(), 'first-conversation'), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid(), 'second-conversation'), ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('refuses a yes from another admin', function (): void {
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn(deleteProductsAdminContext(), 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $result = runDeleteProductsTurn(aiAgentToolTurn(deleteProductsAdminContext(), 'Yes, proceed', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('tells turns apart by message and history when the client sends no request id', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, delete these two products', null), ['skus' => implode(',', $skus)]);

        $sameTurn = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, delete these two products', null), ['skus' => implode(',', $skus)]);

        expect($sameTurn)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', null), ['skus' => implode(',', $skus)]);

        expect($result['result']['deleted'] ?? null)->toBe(2)
            ->and(remainingProducts($skus))->toBe(0);
    });

    it('refuses a yes given after the proposal expired', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $this->travel(11)->minutes();

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });

    it('uses an approval only once', function (): void {
        $context = deleteProductsAdminContext();
        $skus = deletableProductSkus();

        runDeleteProductsTurn(aiAgentToolTurn($context, 'Delete these two products', (string) Str::uuid()), ['skus' => implode(',', $skus)]);
        runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid()), ['skus' => implode(',', $skus)]);

        $recreated = collect($skus)->each(fn (string $sku): Product => Product::factory()->simple()->create(['sku' => $sku]));

        $result = runDeleteProductsTurn(aiAgentToolTurn($context, 'Yes, proceed', (string) Str::uuid()), ['skus' => $recreated->implode(',')]);

        expect($result)->toHaveKey('awaiting_confirmation')
            ->and(remainingProducts($skus))->toBe(2);
    });
});
