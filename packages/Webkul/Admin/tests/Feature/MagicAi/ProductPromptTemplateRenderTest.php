<?php

use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\MagicAI\Facades\MagicAI;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Responses\GeneratedContent;
use Webkul\MagicAI\Services\Prompt\ProductPrompt;
use Webkul\MagicAI\Services\Prompt\Prompt;
use Webkul\Product\Models\Product;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    ProductPrompt::resetInstance();

    $this->variableAttribute('tpl_ai_name');
    $this->variableAttribute('tpl_ai_label', 'text', ['value_per_locale' => 1]);
    $this->templateAttribute('tpl_ai_title');
    $this->templateAttribute('tpl_ai_tagline', ['value_per_locale' => 1]);
});

afterEach(function (): void {
    ProductPrompt::resetInstance();
});

function captureTemplatePrompts(array &$prompts): void
{
    MagicAIPlatform::query()->delete();

    MagicAIPlatform::create([
        'label'      => 'Test Platform',
        'provider'   => 'groq',
        'api_url'    => 'https://api.groq.com/openai/v1',
        'api_key'    => 'test-key',
        'models'     => 'qwen-qwq-32b',
        'is_default' => true,
        'status'     => true,
    ]);

    app(CoreConfigRepository::class)->create(['general' => ['magic_ai' => ['settings' => ['enabled' => '1']]]]);

    MagicAI::shouldReceive('useDefault', 'setPlatformId', 'setModel', 'setTemperature', 'setMaxTokens', 'setSystemPrompt')->andReturnSelf();
    MagicAI::shouldReceive('setPrompt')->andReturnUsing(function (string $prompt) use (&$prompts): mixed {
        $prompts[] = $prompt;

        return MagicAI::getFacadeRoot();
    });
    MagicAI::shouldReceive('translate')->andReturn('{{ tpl_ai_name | upper }} Angebot');
    MagicAI::shouldReceive('askResult')->andReturn(new GeneratedContent('Generated'));
}

it('renders a template the prompt reads', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_ai_name'  => 'Lamp',
        'tpl_ai_title' => '{{ tpl_ai_name | upper }} deal',
    ]]]);

    expect(app(Prompt::class)->getPrompt('Rewrite @tpl_ai_title', $product->id, 'product'))->toBe('Rewrite LAMP deal');
});

it('keeps the template source when the prompt does not render templates', function (): void {
    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_ai_name'  => 'Lamp',
        'tpl_ai_title' => '{{ tpl_ai_name | upper }} deal',
    ]]]);

    expect(app(Prompt::class)->getSourcePrompt('Translate @tpl_ai_title', $product->id, 'product'))
        ->toBe('Translate {{ tpl_ai_name | upper }} deal');
});

it('renders a variant template with the values the variant inherits', function (): void {
    $parent = Product::factory()->configurable()->create(['values' => ['common' => ['tpl_ai_name' => 'Lamp']]]);

    $variant = Product::factory()->simple()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['tpl_ai_title' => '{{ tpl_ai_name }} deal']],
    ]);

    expect(app(Prompt::class)->getPrompt('Rewrite @tpl_ai_title for @tpl_ai_name', $variant->id, 'product'))
        ->toBe('Rewrite Lamp deal for Lamp');
});

it('sends the template source to the translation model', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create(['values' => ['common' => [
        'tpl_ai_name'  => 'Lamp',
        'tpl_ai_title' => '{{ tpl_ai_name | upper }} deal',
    ]]]);

    $prompts = [];

    captureTemplatePrompts($prompts);

    $this->post(route('admin.magic_ai.translate'), [
        'resource_id'   => $product->id,
        'resource_type' => 'product',
        'field'         => 'tpl_ai_title',
        'model'         => 'qwen-qwq-32b',
        'targetLocale'  => 'de_DE',
    ])->assertOk();

    expect($prompts)->toHaveCount(1)
        ->and($prompts[0])->toContain('{{ tpl_ai_name | upper }} deal')
        ->and($prompts[0])->not->toContain('LAMP deal');
});

it('sends the template source to the translation model when it translates all attributes', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create(['values' => [
        'common'          => ['tpl_ai_name' => 'Lamp'],
        'locale_specific' => ['en_US' => ['tpl_ai_tagline' => '{{ tpl_ai_name | upper }} deal']],
    ]]);

    $prompts = [];

    captureTemplatePrompts($prompts);

    $this->post(route('admin.magic_ai.translate.all.attribute'), [
        'resource_id'   => $product->id,
        'resource_type' => 'product',
        'attributes'    => 'tpl_ai_tagline',
        'model'         => 'qwen-qwq-32b',
        'locale'        => 'en_US',
        'targetLocale'  => 'de_DE',
    ])->assertOk();

    expect($prompts)->toHaveCount(1)
        ->and($prompts[0])->toContain('{{ tpl_ai_name | upper }} deal')
        ->and($prompts[0])->not->toContain('LAMP deal');
});

it('renders a locale-scoped template in the requested locale for a content request', function (): void {
    $this->loginAsAdmin();

    $product = Product::factory()->simple()->create(['values' => ['locale_specific' => [
        'en_US' => ['tpl_ai_label' => 'Lamp', 'tpl_ai_tagline' => '{{ tpl_ai_label }} deal'],
        'de_DE' => ['tpl_ai_label' => 'Lampe', 'tpl_ai_tagline' => '{{ tpl_ai_label }} Angebot'],
    ]]]);

    $prompts = [];

    captureTemplatePrompts($prompts);

    $this->postJson(route('admin.magic_ai.content'), [
        'resource_id'   => $product->id,
        'resource_type' => 'product',
        'prompt'        => 'Describe @tpl_ai_tagline',
        'model'         => 'qwen-qwq-32b',
        'locale'        => 'de_DE',
    ])->assertOk();

    expect($prompts)->toHaveCount(1)
        ->and($prompts[0])->toStartWith('Describe Lampe Angebot');
});
