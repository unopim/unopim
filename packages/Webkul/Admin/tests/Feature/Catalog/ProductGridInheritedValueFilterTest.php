<?php

use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Product\Models\Product;

beforeEach(function (): void {
    config(['elasticsearch.enabled' => false]);

    $this->loginAsAdmin();

    $this->code = 'inh_flt_'.Str::lower(Str::random(6));

    Attribute::factory()->create(['code' => $this->code, 'type' => 'text', 'is_filterable' => true]);

    $this->parent = Product::factory()->configurable()->withVariantProduct()->create(['sku' => 'inh-flt-parent-'.Str::lower(Str::random(4))]);
    $this->variant = Product::where('parent_id', $this->parent->id)->firstOrFail();

    $this->setCommonValue = function (Product $product, ?string $value): void {
        $values = $product->values ?? [];

        if ($value === null) {
            unset($values['common'][$this->code]);
        } else {
            $values['common'][$this->code] = $value;
        }

        $product->values = $values;
        $product->save();
    };

    $this->gridSkus = function (array $filters): array {
        app()->forgetInstance(AttributeService::class);

        return collect(
            $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->json('GET', route('admin.catalog.products.index'), [
                    'filters'    => $filters,
                    'pagination' => ['page' => 1, 'per_page' => 50],
                ])->assertOk()->json('records')
        )->pluck('sku')->all();
    };
});

it('filters a variant by an attribute value it inherits from its parent', function (): void {
    ($this->setCommonValue)($this->parent, 'inherited-alpha');
    ($this->setCommonValue)($this->variant, null);

    $skus = ($this->gridSkus)([$this->code => [['operator' => 'has', 'value' => 'inherited-alpha']]]);

    expect($skus)->toContain($this->parent->sku, $this->variant->sku);
});

it('matches a variant by its own value when it overrides the inherited one', function (): void {
    ($this->setCommonValue)($this->parent, 'inherited-alpha');
    ($this->setCommonValue)($this->variant, 'own-beta');

    expect(($this->gridSkus)([$this->code => [['operator' => 'has', 'value' => 'inherited-alpha']]]))
        ->toContain($this->parent->sku)
        ->not->toContain($this->variant->sku)
        ->and(($this->gridSkus)([$this->code => [['operator' => 'has', 'value' => 'own-beta']]]))
        ->toContain($this->variant->sku)
        ->not->toContain($this->parent->sku);
});

it('treats a variant as empty only when it inherits no value either', function (): void {
    ($this->setCommonValue)($this->parent, 'inherited-alpha');
    ($this->setCommonValue)($this->variant, null);

    expect(($this->gridSkus)([$this->code => [['operator' => 'blank', 'value' => '']]]))
        ->not->toContain($this->parent->sku)
        ->not->toContain($this->variant->sku);
});

it('finds a variant in the quick search by a value it inherits from its parent', function (): void {
    config(['products.search_fields' => ['sku', $this->code]]);

    ($this->setCommonValue)($this->parent, 'quicksearchinherited');
    ($this->setCommonValue)($this->variant, null);

    expect(($this->gridSkus)(['all' => ['quicksearchinherited']]))
        ->toContain($this->parent->sku, $this->variant->sku);
});
