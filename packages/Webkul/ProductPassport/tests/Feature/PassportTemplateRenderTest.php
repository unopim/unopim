<?php

use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Core\Models\Locale;
use Webkul\Product\Contracts\ProductValuesRenderer as ProductValuesRendererContract;
use Webkul\Product\Contracts\TemplateRenderer;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Models\ProductProxy;
use Webkul\Product\Templates\ProductValuesRenderer;
use Webkul\Product\Templates\TemplateParser;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;
use Webkul\ProductPassport\Services\PassportPayloadBuilder;
use Webkul\Publication\Services\Publisher;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    $this->family = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create();

    $this->passportTemplateFor($this->family, [
        'dpp_name'       => ['attribute' => $this->variableAttribute('tpl_dpp_name')],
        'dpp_local_name' => ['attribute' => $this->variableAttribute('tpl_dpp_local_name', 'text', ['value_per_locale' => 1])],
        'dpp_title'      => ['attribute' => $this->templateAttribute('tpl_dpp_title')],
        'dpp_care'       => ['attribute' => $this->templateAttribute('tpl_dpp_care', ['enable_wysiwyg' => 1])],
    ]);
});

it('publishes the rendered template value and keeps the source on the product', function (): void {
    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $this->family->id,
        'values'              => ['common' => ['tpl_dpp_name' => 'Lamp', 'tpl_dpp_title' => '{{ tpl_dpp_name | upper }} passport']],
    ]);

    $payload = resolve(PassportPayloadBuilder::class)->build($product, $this->publicationContextFor($product));

    expect(collect($payload['sections'][0]['fields'])->firstWhere('code', 'dpp_title')['value'])->toBe('LAMP passport')
        ->and(json_encode($payload))->not->toContain('{{')
        ->and($product->fresh()->values['common']['tpl_dpp_title'])->toBe('{{ tpl_dpp_name | upper }} passport');
});

it('renders the template with the value of the passport locale', function (): void {
    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $this->family->id,
        'values'              => [
            'common'          => ['tpl_dpp_title' => '{{ tpl_dpp_local_name }} passport'],
            'locale_specific' => [
                'en_US' => ['tpl_dpp_local_name' => 'Lamp'],
                'de_DE' => ['tpl_dpp_local_name' => 'Lampe'],
            ],
        ],
    ]);

    $context = $this->publicationContextFor($product, $this->templateChannel(), Locale::query()->where('code', 'de_DE')->firstOrFail());

    $payload = resolve(PassportPayloadBuilder::class)->build($product, $context);

    expect(collect($payload['sections'][0]['fields'])->firstWhere('code', 'dpp_title')['value'])->toBe('Lampe passport');
});

it('renders the template a variant inherits with the variant values', function (): void {
    $parent = ProductProxy::factory()->configurable()->create([
        'attribute_family_id' => $this->family->id,
        'values'              => ['common' => ['tpl_dpp_name' => 'Lamp', 'tpl_dpp_title' => '{{ tpl_dpp_name }} passport']],
    ]);

    $variant = ProductProxy::factory()->create([
        'attribute_family_id' => $this->family->id,
        'parent_id'           => $parent->id,
        'values'              => ['common' => ['tpl_dpp_name' => 'Desk Lamp']],
    ]);

    $payload = resolve(PassportPayloadBuilder::class)->build($variant, $this->publicationContextFor($variant));

    expect(collect($payload['sections'][0]['fields'])->firstWhere('code', 'dpp_title')['value'])->toBe('Desk Lamp passport');
});

it('renders a rich-text template before it sanitizes it', function (): void {
    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $this->family->id,
        'values'              => ['common' => [
            'tpl_dpp_name' => 'Lamp',
            'tpl_dpp_care' => '<p>Wash the {{ tpl_dpp_name }} by hand.</p><script>alert(1)</script>',
        ]],
    ]);

    $payload = resolve(PassportPayloadBuilder::class)->build($product, $this->publicationContextFor($product));

    $field = collect($payload['sections'][0]['fields'])->firstWhere('code', 'dpp_care');

    expect($field['value'])->toContain('<p>Wash the Lamp by hand.</p>')
        ->and($field['value'])->not->toContain('<script>')
        ->and($field['value_text'])->toBe('Wash the Lamp by hand.');
});

it('renders a template only with the attributes the passport publishes at or below the field tier', function (): void {
    $family = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create();

    $this->variableAttribute('tpl_dpp_cost');

    $this->passportTemplateFor($family, [
        'dpp_brand'    => ['attribute' => $this->variableAttribute('tpl_dpp_brand')],
        'dpp_supplier' => ['attribute' => $this->variableAttribute('tpl_dpp_supplier'), 'tier' => 'operator'],
        'dpp_summary'  => ['attribute' => $this->templateAttribute('tpl_dpp_summary')],
        'dpp_audit'    => ['attribute' => $this->templateAttribute('tpl_dpp_audit'), 'tier' => 'operator'],
    ]);

    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $family->id,
        'values'              => ['common' => [
            'tpl_dpp_brand'    => 'Lumo',
            'tpl_dpp_supplier' => 'Acme',
            'tpl_dpp_cost'     => 'EUR 4.20',
            'tpl_dpp_summary'  => '{{ tpl_dpp_brand }}/{{ tpl_dpp_supplier }}/{{ tpl_dpp_cost }}',
            'tpl_dpp_audit'    => '{{ tpl_dpp_brand }}/{{ tpl_dpp_supplier }}/{{ tpl_dpp_cost }}',
        ]],
    ]);

    $payload = resolve(PassportPayloadBuilder::class)->build($product, $this->publicationContextFor($product));

    expect(collect($payload['tiers']['consumer']['fields'])->firstWhere('code', 'dpp_summary')['value'])->toBe('Lumo//')
        ->and(collect($payload['tiers']['operator']['fields'])->firstWhere('code', 'dpp_audit')['value'])->toBe('Lumo/Acme/')
        ->and(json_encode($payload['tiers']['consumer']))->not->toContain('Acme')
        ->and(json_encode($payload))->not->toContain('EUR 4.20');
});

it('spends one read byte budget across every tier of a passport build', function (): void {
    $family = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create();

    $this->passportTemplateFor($family, [
        'dpp_brand'   => ['attribute' => $this->variableAttribute('tpl_dpp_brand')],
        'dpp_summary' => ['attribute' => $this->templateAttribute('tpl_dpp_summary')],
        'dpp_audit'   => ['attribute' => $this->templateAttribute('tpl_dpp_audit'), 'tier' => 'operator'],
    ]);

    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $family->id,
        'values'              => ['common' => [
            'tpl_dpp_brand'   => 'Lumo',
            'tpl_dpp_summary' => '{{ tpl_dpp_brand }} lamp',
            'tpl_dpp_audit'   => '{{ tpl_dpp_brand }} audit',
        ]],
    ]);

    $recorder = new class(app(TemplateRenderer::class), app(TemplateParser::class), app(AttributeService::class), app(VariantValueResolver::class)) extends ProductValuesRenderer
    {
        public array $budgets = [];

        public function renderScope(array $values, ?string $channel = null, ?string $locale = null, int &$remainingBytes = PHP_INT_MAX): array
        {
            $this->budgets[] = $remainingBytes;

            return parent::renderScope($values, $channel, $locale, $remainingBytes);
        }
    };

    $this->app->instance(ProductValuesRendererContract::class, $recorder);

    $payload = resolve(PassportPayloadBuilder::class)->build($product, $this->publicationContextFor($product));

    expect(collect($payload['tiers']['operator']['fields'])->firstWhere('code', 'dpp_audit')['value'])->toBe('Lumo audit')
        ->and($recorder->budgets)->toHaveCount(2)
        ->and($recorder->budgets[0])->toBe(ProductValuesRendererContract::MAX_READ_RENDERED_BYTES)
        ->and($recorder->budgets[1])->toBeLessThan($recorder->budgets[0]);
});

it('mints no new version when a passport with a template is published again', function (): void {
    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $this->family->id,
        'values'              => ['common' => ['tpl_dpp_name' => 'Lamp', 'tpl_dpp_title' => '{{ tpl_dpp_name }} passport']],
    ]);

    $context = $this->publicationContextFor($product);

    $this->enablePublicTier($context->channel->code);
    $this->enablePassportPublishing($context->channel->code);

    $publisher = resolve(Publisher::class);

    $version = $publisher->publish($product, $context->channel, $context->locale, 'dpp');

    expect($version)->not->toBeNull()
        ->and(json_encode($version->payload))->not->toContain('{{')
        ->and($publisher->publish($product, $context->channel, $context->locale, 'dpp'))->toBeNull();
});
