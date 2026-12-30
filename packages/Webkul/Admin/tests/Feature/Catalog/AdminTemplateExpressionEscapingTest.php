<?php

use Illuminate\Support\Facades\Blade;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeGroup;
use Webkul\Core\Models\Channel;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\Product\Models\Product;

beforeEach(function (): void {
    $this->loginAsAdmin();
});

it('wraps product edit dynamic labels, channel name, and header SKU in v-pre', function (): void {
    $groupPayload = 'Group {{ 7 * 7 }}';
    $attrPayload = 'Attr {{ 7 * 7 }}';
    $channelPayload = 'Chan {{ 7 * 7 }}';
    $skuPayload = 'Sku {{ 7 * 7 }}';

    $product = Product::factory()->create([
        'sku' => $skuPayload,
    ]);

    $channel = Channel::query()->where('code', core()->getDefaultChannelCode())->firstOrFail();
    $channel->translateOrNew('en_US')->name = $channelPayload;
    $channel->save();

    $group = AttributeGroup::query()->firstOrFail();
    $group->translateOrNew('en_US')->name = $groupPayload;
    $group->save();

    $attribute = Attribute::query()->where('code', 'sku')->firstOrFail();
    $attribute->translateOrNew('en_US')->name = $attrPayload;
    $attribute->save();

    $content = $this->get(route('admin.catalog.products.edit', $product->id))
        ->assertOk()
        ->getContent();

    expect($content)
        ->toMatch('/<p[^>]*\bv-pre\b[^>]*>\s*'.preg_quote(e($groupPayload), '/').'\s*<\/p>/')
        ->toMatch('/<span\s+v-pre>'.preg_quote(e($attrPayload), '/').'<\/span>/')
        ->toMatch('/<span\s+v-pre>'.preg_quote(e($channelPayload), '/').'<\/span>/')
        ->toMatch('/<h1[^>]*\bv-pre\b[^>]*>[^<]*'.preg_quote(e($skuPayload), '/').'[^<]*<\/h1>/')
        ->toMatch('/<span[^>]*\bv-pre\b[^>]*>[^<]*'.preg_quote(e($skuPayload), '/').'[^<]*<\/span>/');
});

it('wraps import view code and file path in v-pre', function (): void {
    $codePayload = 'Imp {{ 7 * 7 }}';
    $filePayload = 'File {{ 7 * 7 }}.csv';

    $import = JobInstances::factory()->create([
        'type'        => 'import',
        'action'      => 'append',
        'entity_type' => 'products',
        'code'        => $codePayload,
        'file_path'   => $filePayload,
    ]);

    $content = $this->get(route('admin.settings.data_transfer.imports.import-view', $import->id))
        ->assertOk()
        ->getContent();

    expect($content)
        ->toMatch('/<span\s+v-pre>[^<]*'.preg_quote(e(ucfirst(strtolower($codePayload))), '/').'[^<]*<\/span>/')
        ->toMatch('/<span[^>]*\bv-pre\b[^>]*>\s*'.preg_quote(e($codePayload), '/').'\s*<\/span>/')
        ->toMatch('/<span[^>]*\bv-pre\b[^>]*>\s*'.preg_quote(e($filePayload), '/').'\s*<\/span>/');
});

it('wraps export view code and file format in v-pre', function (): void {
    $codePayload = 'Exp {{ 7 * 7 }}';
    $formatPayload = 'csv {{ 7 * 7 }}';

    $export = JobInstances::factory()->create([
        'type'        => 'export',
        'action'      => 'fetch',
        'entity_type' => 'products',
        'code'        => $codePayload,
        'filters'     => [
            'file_format' => $formatPayload,
        ],
    ]);

    $content = $this->get(route('admin.settings.data_transfer.exports.export-view', $export->id))
        ->assertOk()
        ->getContent();

    expect($content)
        ->toMatch('/<span\s+v-pre>[^<]*'.preg_quote(e(ucfirst(strtolower($codePayload))), '/').'[^<]*<\/span>/')
        ->toMatch('/<span[^>]*\bv-pre\b[^>]*>\s*'.preg_quote(e($codePayload), '/').'\s*<\/span>/')
        ->toMatch('/<span[^>]*\bv-pre\b[^>]*>\s*'.preg_quote(e($formatPayload), '/').'\s*<\/span>/');
});

it('wraps heading title and subtitle in v-pre while leaving slot mode untouched', function (): void {
    $titlePayload = 'Title {{ 7 * 7 }}';
    $subtitlePayload = 'Subtitle {{ 7 * 7 }}';

    $withTitle = Blade::render(
        '<x-admin::heading :title="$title" :subtitle="$subtitle" as="h1" />',
        ['title' => $titlePayload, 'subtitle' => $subtitlePayload]
    );

    expect($withTitle)
        ->toMatch('/<h1[^>]*\bv-pre\b[^>]*>'.preg_quote(e($titlePayload), '/').'<\/h1>/')
        ->toMatch('/<p[^>]*\bv-pre\b[^>]*>'.preg_quote(e($subtitlePayload), '/').'<\/p>/');

    $withSlot = Blade::render('<x-admin::heading as="h2"><span>@{{ expr }}</span></x-admin::heading>');

    expect($withSlot)
        ->not->toContain('v-pre')
        ->toContain('<span>{{ expr }}</span>');
});

it('wraps media field instructions in v-pre', function (): void {
    $payload = 'Instructions {{ 7 * 7 }}';

    $html = Blade::render(
        '<x-admin::media.field :instructions="$instructions"><div>slot</div></x-admin::media.field>',
        ['instructions' => $payload]
    );

    expect($html)->toMatch('/<p[^>]*\bv-pre\b[^>]*>'.preg_quote(e($payload), '/').'<\/p>/');
});

it('serializes translate button string props as JSON literals', function (): void {
    $field = Attribute::query()->where('code', 'sku')->firstOrFail();
    $fieldLabel = "Label ' {{ 7 * 7 }}";
    $value = "Val ' {{ 7 * 7 }}";

    $html = view('admin::catalog.products.edit.fields.translate-button', [
        'field'                    => $field,
        'value'                    => $value,
        'fieldLabel'               => $fieldLabel,
        'fieldType'                => 'text',
        'currentLocaleCode'        => 'en_US',
        'currentChannelCode'       => 'default',
        'globaltranslationEnabled' => 1,
        'channelValue'             => 'default',
        'localeValue'              => 'en_US',
        'targetChannel'            => 'default',
        'targetlocales'            => json_encode(['en_US']),
        'model'                    => "model'x",
    ])->render();

    expect($html)
        ->toContain(":field='".json_encode($fieldLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)."'")
        ->toContain(":value='".json_encode(json_encode(e($value)), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)."'")
        ->not->toContain(":field=\"'");
});

it('serializes multiselect control error key with JSON encoding', function (): void {
    $name = "values[en_US][a'b]";

    $html = Blade::render(
        '<x-admin::form.control-group.control type="multiselect" :name="$name" options="[]" />',
        ['name' => $name]
    );

    expect($html)
        ->toContain('errors['.json_encode($name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT).']')
        ->not->toContain("errors['");
});

it('compiles image control error key without leaking literal @json directive', function (): void {
    $name = "values[en_US][a'b]";

    $html = Blade::render(
        '<x-admin::form.control-group.control type="image" :name="$name" />',
        ['name' => $name]
    );

    expect($html)
        ->not->toContain('@json')
        ->toContain('errors['.e(json_encode($name, 15)).']');
});
