<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Product\Models\Product;
use Webkul\Product\Templates\RenderedValueIndexer;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    $this->channel = $this->templateChannel(['EUR'], ['en_US', 'de_DE']);

    $this->variableAttribute('ri_name', 'text', ['value_per_locale' => 1]);
    $this->variableAttribute('ri_color');
    $this->variableAttribute('ri_plain', 'textarea');
    $this->templateAttribute('ri_title');
    $this->templateAttribute('ri_headline', ['value_per_locale' => 1]);

    $this->indexer = app(RenderedValueIndexer::class);

    $this->renderedRow = function (int $productId, string $locale): ?array {
        $row = DB::table('product_rendered_values')
            ->where('product_id', $productId)
            ->where('channel_id', $this->channel->id)
            ->where('locale_id', DB::table('locales')->where('code', $locale)->value('id'))
            ->first();

        return $row ? json_decode($row->values, true) : null;
    };

    $this->dependencies = fn (int $productId): array => DB::table('product_template_dependencies')
        ->where('product_id', $productId)
        ->orderBy('attribute_code')
        ->pluck('attribute_code')
        ->all();
});

it('stores the rendered template values of each channel and locale at the paths of the product values', function (): void {
    $product = Product::factory()->create([
        'values' => [
            'common'          => ['ri_title' => '{{ ri_color }} edition', 'ri_color' => 'Red'],
            'locale_specific' => [
                'en_US' => ['ri_name' => 'Glasses', 'ri_headline' => '{{ ri_name | upper }}'],
                'de_DE' => ['ri_name' => 'Brille', 'ri_headline' => '{{ ri_name | upper }}'],
            ],
        ],
    ]);

    $this->indexer->refresh([$product->id]);

    expect(($this->renderedRow)($product->id, 'en_US'))->toEqual([
        'common'          => ['ri_title' => 'Red edition'],
        'locale_specific' => ['en_US' => ['ri_headline' => 'GLASSES']],
    ])
        ->and(($this->renderedRow)($product->id, 'de_DE'))->toEqual([
            'common'          => ['ri_title' => 'Red edition'],
            'locale_specific' => ['de_DE' => ['ri_headline' => 'BRILLE']],
        ]);
});

it('renders a template inherited from the parent with the variant values', function (): void {
    $parent = Product::factory()->configurable()->create([
        'values' => ['common' => ['ri_title' => '{{ ri_color }} edition']],
    ]);

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => $parent->sku.'-blue', 'ri_color' => 'Blue']],
    ]);

    $this->indexer->refresh([$parent->id, $variant->id]);

    expect(($this->renderedRow)($variant->id, 'en_US')['common']['ri_title'])->toBe('Blue edition')
        ->and(($this->dependencies)($variant->id))->toBe(['ri_color', 'ri_title']);
});

it('stores no row for a product without a template and removes the rows of a product that loses its template', function (): void {
    $plain = Product::factory()->create(['values' => ['common' => ['ri_color' => 'Red']]]);

    $templated = Product::factory()->create(['values' => ['common' => ['ri_title' => '{{ ri_color }} edition', 'ri_color' => 'Red']]]);

    $this->indexer->refresh([$plain->id, $templated->id]);

    expect(($this->renderedRow)($plain->id, 'en_US'))->toBeNull()
        ->and(($this->dependencies)($plain->id))->toBe([])
        ->and(($this->renderedRow)($templated->id, 'en_US'))->not->toBeNull();

    DB::table('products')->where('id', $templated->id)->update([
        'values' => json_encode(['common' => ['ri_title' => 'Plain title', 'ri_color' => 'Red']]),
    ]);

    $this->indexer->refresh([$templated->id]);

    expect(($this->renderedRow)($templated->id, 'en_US'))->toBeNull()
        ->and(($this->dependencies)($templated->id))->toBe([]);
});

it('records the attributes a template holds and reads, including those read through another template', function (): void {
    $product = Product::factory()->create([
        'values' => [
            'common'          => ['ri_title' => 'Title: {{ ri_headline }}'],
            'locale_specific' => ['en_US' => ['ri_name' => 'Glasses', 'ri_headline' => '{{ ri_name | upper }}']],
        ],
    ]);

    $this->indexer->refresh([$product->id]);

    expect(($this->dependencies)($product->id))->toBe(['ri_headline', 'ri_name', 'ri_title'])
        ->and(($this->renderedRow)($product->id, 'en_US')['common']['ri_title'])->toBe('Title: GLASSES');
});

it('keeps the value of an attribute that cannot render templates out of the rows but records it as a dependency', function (): void {
    $product = Product::factory()->create([
        'values' => ['common' => ['ri_plain' => '{{ ri_color }} stays text', 'ri_color' => 'Red']],
    ]);

    $this->indexer->refresh([$product->id]);

    expect(($this->renderedRow)($product->id, 'en_US'))->toBeNull()
        ->and(($this->dependencies)($product->id))->toBe(['ri_color', 'ri_plain']);
});

it('removes the rows of a deleted channel', function (): void {
    $product = Product::factory()->create(['values' => ['common' => ['ri_title' => '{{ ri_color }} edition', 'ri_color' => 'Red']]]);

    $this->indexer->refresh([$product->id]);

    $channelId = $this->channel->id;

    $this->channel->delete();

    expect(DB::table('product_rendered_values')->where('channel_id', $channelId)->exists())->toBeFalse();
});

it('removes on rebuild the rows of products that no longer hold a template', function (): void {
    $plain = Product::factory()->create(['values' => ['common' => ['ri_color' => 'Red']]]);

    $templated = Product::factory()->create(['values' => ['common' => ['ri_title' => '{{ ri_color }} edition', 'ri_color' => 'Red']]]);

    DB::table('product_rendered_values')->insert([
        'product_id' => $plain->id,
        'channel_id' => $this->channel->id,
        'locale_id'  => DB::table('locales')->where('code', 'en_US')->value('id'),
        'values'     => json_encode(['common' => ['ri_title' => 'Old title']]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('product_template_dependencies')->insert(['product_id' => $plain->id, 'attribute_code' => 'ri_title']);

    $this->indexer->rebuild();

    expect(($this->renderedRow)($plain->id, 'en_US'))->toBeNull()
        ->and(($this->dependencies)($plain->id))->toBe([])
        ->and(($this->renderedRow)($templated->id, 'en_US')['common']['ri_title'])->toBe('Red edition');
});

it('leaves a product whose templates outgrow the rendered byte budget out of the rows and logs a warning', function (): void {
    Log::spy();

    $product = Product::factory()->create(['values' => ['common' => ['ri_title' => '{{ ri_color }} edition', 'ri_color' => 'Red']]]);

    app()->make(RenderedValueIndexer::class, ['maxBatchRenderedBytes' => 5])->refresh([$product->id]);

    expect(($this->renderedRow)($product->id, 'en_US'))->toBeNull()
        ->and(($this->dependencies)($product->id))->toBe(['ri_color', 'ri_title']);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context = []): bool => str_contains($message, 'left out of the rendered search values') && ($context['product_id'] ?? null) === $product->id)
        ->once();
});

it('renders the template values of every product through the console command', function (): void {
    $product = Product::factory()->create(['values' => ['common' => ['ri_title' => '{{ ri_color }} edition', 'ri_color' => 'Red']]]);

    $this->artisan('unopim:product:render-templates', ['--chunk' => 50])
        ->expectsOutputToContain('Rendered the template values of')
        ->assertSuccessful();

    expect(($this->renderedRow)($product->id, 'en_US')['common']['ri_title'])->toBe('Red edition');
});

it('schedules the template render command', function (): void {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('php artisan unopim:product:render-templates')
        ->assertSuccessful();
});

it('rejects a chunk that is not a whole number from 1 to 10000', function (string $chunk): void {
    $this->artisan('unopim:product:render-templates', ['--chunk' => $chunk])
        ->expectsOutputToContain('The --chunk option must be a whole number from 1 to 10000.')
        ->assertFailed();
})->with(['0', '-1', 'abc', '1.5', '10001']);
