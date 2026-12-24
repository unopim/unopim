<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Support\ProductContext;
use Webkul\CalculatedAttribute\Contracts\CategoryPathProvider;
use Webkul\CalculatedAttribute\Expression\FormulaFunctions;
use Webkul\CalculatedAttribute\Expression\SafeExpressionLanguage;
use Webkul\CalculatedAttribute\Services\AttributeRegistry;
use Webkul\CalculatedAttribute\Services\CalculatedValueResolver;
use Webkul\CalculatedAttribute\Services\CategoryPathResolver;
use Webkul\CalculatedAttribute\Services\FormulaCompiler;
use Webkul\CalculatedAttribute\Services\FormulaValidator;
use Webkul\CalculatedAttribute\Tests\Support\FakeCategoryPaths;
use Webkul\CalculatedAttribute\Tests\Support\InMemoryAttributeRegistry;
use Webkul\CalculatedAttribute\View\Composers\CalculatedFieldValues;
use Webkul\Category\Models\Category;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function calcRoundPayload(array $overrides = []): array
{
    return array_merge([
        'code'              => 'calc_'.Str::random(6),
        'type'              => 'calculated',
        'formula'           => 'upper(sku)',
        'value_per_locale'  => 0,
        'value_per_channel' => 0,
        'labels'            => ['en_US' => 'Calculated'],
    ], $overrides);
}

it('keeps the package-owned formula column out of the core fillable list', function (): void {
    expect((new Attribute)->getFillable())->not->toContain('formula');
});

it('still stores a formula submitted through the api', function (): void {
    $payload = calcRoundPayload(['formula' => '  upper(sku)  ']);

    $this->withHeaders($this->getAuthenticationHeaders())
        ->json('POST', route('admin.api.attributes.store'), $payload)
        ->assertSuccessful();

    $this->assertDatabaseHas('attributes', ['code' => $payload['code'], 'formula' => 'upper(sku)']);
});

it('still updates a formula through the api and keeps it on a partial update', function (): void {
    $headers = $this->getAuthenticationHeaders();
    $payload = calcRoundPayload();

    $this->withHeaders($headers)->json('POST', route('admin.api.attributes.store'), $payload)->assertSuccessful();

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attributes.update', $payload['code']), ['formula' => 'lower(sku)'])
        ->assertSuccessful();

    $this->assertDatabaseHas('attributes', ['code' => $payload['code'], 'formula' => 'lower(sku)']);

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attributes.update', $payload['code']), ['labels' => ['en_US' => 'Renamed']])
        ->assertSuccessful();

    $this->assertDatabaseHas('attributes', ['code' => $payload['code'], 'formula' => 'lower(sku)']);
});

it('refuses a calculated attribute flagged as required, unique or filterable', function (string $flag): void {
    $payload = calcRoundPayload([$flag => 1]);

    $this->withHeaders($this->getAuthenticationHeaders())
        ->json('POST', route('admin.api.attributes.store'), $payload)
        ->assertStatus(422)
        ->assertJsonStructure(['errors' => [$flag]]);

    $this->assertDatabaseMissing('attributes', ['code' => $payload['code']]);
})->with(['is_required', 'is_unique', 'is_filterable']);

it('accepts the flags switched off on a calculated attribute', function (): void {
    $payload = calcRoundPayload(['is_required' => 0, 'is_unique' => 0, 'is_filterable' => 0]);

    $this->withHeaders($this->getAuthenticationHeaders())
        ->json('POST', route('admin.api.attributes.store'), $payload)
        ->assertSuccessful();
});

it('refuses the flags on the admin form for a calculated attribute', function (): void {
    $this->loginAsAdmin();

    $payload = calcRoundPayload(['is_required' => 1]);

    $this->postJson(route('admin.catalog.attributes.store'), $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('is_required');
});

it('still allows the flags on attributes of other types', function (): void {
    $this->loginAsAdmin();

    $code = 'plain_'.Str::random(6);

    $this->postJson(route('admin.catalog.attributes.store'), ['code' => $code, 'type' => 'text', 'is_required' => 1])
        ->assertStatus(302);

    $this->assertDatabaseHas('attributes', ['code' => $code, 'is_required' => 1]);
});

it('answers whether anything is calculated with one count query and no full load', function (): void {
    Attribute::query()->where('type', Attribute::CALCULATED_FIELD_TYPE)->delete();

    $registry = app(AttributeRegistry::class);
    $registry->flush();

    DB::flushQueryLog();
    DB::enableQueryLog();

    expect($registry->hasCalculated())->toBeFalse()
        ->and($registry->calculatedCodes())->toBe([])
        ->and($registry->hasCalculated())->toBeFalse();

    $queries = array_column(DB::getQueryLog(), 'query');

    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toContain('count(')
        ->and($queries[0])->not->toContain('formula');
});

it('checks attribute deletion without loading the attribute table when nothing is calculated', function (): void {
    Attribute::query()->where('type', Attribute::CALCULATED_FIELD_TYPE)->delete();

    app(AttributeRegistry::class)->flush();

    DB::flushQueryLog();
    DB::enableQueryLog();

    expect(app(FormulaValidator::class)->dependents('sku'))->toBe([]);

    $queries = array_column(DB::getQueryLog(), 'query');

    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and($queries[0])->toContain('count(');
});

it('shows the read-only hint through the admin help component', function (): void {
    $html = view('calculated_attribute::catalog.products.calculated-field', [
        'field'     => (object) ['code' => 'calc_code'],
        'fieldName' => 'values[common][calc_code]',
        'value'     => 'X',
    ])->render();

    $help = Blade::render('<x-admin::form.control-group.help>{{ $hint }}</x-admin::form.control-group.help>', [
        'hint' => trans('calculated_attribute::app.formula.read-only-hint'),
    ]);

    expect(preg_replace('/\s+/', ' ', $html))->toContain(trim(preg_replace('/\s+/', ' ', $help)))
        ->and($html)->not->toContain('<span class="text-xs');
});

it('does not write a formula from the ambient request when an attribute is saved outside the attribute endpoints', function (): void {
    $attribute = Attribute::factory()->create([
        'code'    => 'calc_'.Str::random(6),
        'type'    => 'calculated',
        'formula' => 'upper(sku)',
    ]);

    request()->merge(['formula' => 'lower(sku)']);

    $attribute->fresh()->forceFill(['position' => 7])->save();

    expect($attribute->fresh()->formula)->toBe('upper(sku)');
});

it('evaluates the formulas once per product page, not once per attribute group panel', function (): void {
    $resolver = Mockery::mock(CalculatedValueResolver::class);
    $resolver->shouldReceive('hasDerivedValues')->andReturn(true);
    $resolver->shouldReceive('mergeForProduct')->once()->andReturn(['common' => ['calc' => 'X']]);

    $composer = new CalculatedFieldValues($resolver);

    $product = (object) ['id' => 5, 'values' => []];
    $channel = (object) ['code' => 'default'];
    $locale = (object) ['code' => 'en_US'];

    foreach (range(1, 3) as $group) {
        $view = Mockery::mock(View::class);
        $view->shouldReceive('getData')->andReturn(['product' => $product, 'currentChannel' => $channel, 'currentLocale' => $locale]);
        $view->shouldReceive('with')->once()->with('fieldValues', ['common' => ['calc' => 'X']]);

        $composer->compose($view);
    }

    expect(app(CalculatedFieldValues::class))->toBe(app(CalculatedFieldValues::class));
});

it('preloads the categories of a whole export batch in one go', function (): void {
    $registry = new InMemoryAttributeRegistry([
        'path' => ['type' => 'calculated', 'formula' => "category_label_path('/')"],
    ]);

    $language = new SafeExpressionLanguage(new FormulaFunctions(new FakeCategoryPaths));

    $categories = Mockery::mock(CategoryPathProvider::class);
    $categories->shouldReceive('preload')->once()->with(['a', 'b', 'c']);

    (new CalculatedValueResolver($language, new FormulaCompiler($language, $registry), $registry, $categories))->prepare([
        new ProductContext(categories: ['a', 'b']),
        new ProductContext(categories: ['b', 'c']),
    ]);
});

it('skips the preload when no formula reads categories', function (): void {
    $registry = new InMemoryAttributeRegistry([
        'upper_sku' => ['type' => 'calculated', 'formula' => 'upper(sku)'],
    ]);

    $language = new SafeExpressionLanguage(new FormulaFunctions(new FakeCategoryPaths));

    $categories = Mockery::mock(CategoryPathProvider::class);
    $categories->shouldNotReceive('preload');

    (new CalculatedValueResolver($language, new FormulaCompiler($language, $registry), $registry, $categories))
        ->prepare([new ProductContext(categories: ['a'])]);
});

it('answers category paths of a preloaded batch without further queries', function (): void {
    $root = Category::factory()->create(['parent_id' => null]);
    $branch = Category::factory()->create(['parent_id' => $root->id]);

    $codes = collect(range(1, 3))
        ->map(fn (): string => Category::factory()->create(['parent_id' => $branch->id])->code)
        ->push($branch->code)
        ->all();

    $resolver = app(CategoryPathResolver::class);
    $resolver->flush();
    $resolver->preload($codes);

    DB::flushQueryLog();
    DB::enableQueryLog();

    foreach ($codes as $code) {
        $resolver->deepestPath([$code], 'en_US');
    }

    $queries = DB::getQueryLog();

    DB::disableQueryLog();

    expect($queries)->toBe([]);
});

it('loads only calculated attributes and what their formulas reference, not the whole table', function (): void {
    $source = Attribute::factory()->create(['code' => 'src_'.Str::random(6), 'type' => 'text']);

    Attribute::factory()->count(3)->create();

    Attribute::factory()->create([
        'code'    => 'calc_'.Str::random(6),
        'type'    => 'calculated',
        'formula' => "concat('-', {$source->code}, sku)",
    ]);

    $registry = app(AttributeRegistry::class);
    $registry->flush();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $registry->all();

    $queries = DB::getQueryLog();

    DB::disableQueryLog();

    $loaded = array_keys($registry->all());

    expect($loaded)->toContain($source->code)
        ->and($loaded)->toContain('sku')
        ->and(count($loaded))->toBeLessThan(Attribute::query()->count())
        ->and(collect($queries)->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'attributes') && ! str_contains($sql, 'where'))->all())->toBe([]);
});

it('looks up a code outside the snapshot on demand and remembers a missing one', function (): void {
    $other = Attribute::factory()->create(['code' => 'other_'.Str::random(6), 'type' => 'text']);

    Attribute::factory()->create(['code' => 'calc_'.Str::random(6), 'type' => 'calculated', 'formula' => 'upper(sku)']);

    $registry = app(AttributeRegistry::class);
    $registry->flush();
    $registry->all();

    expect($registry->exists($other->code))->toBeTrue()
        ->and($registry->exists('does_not_exist_'.Str::random(4)))->toBeFalse();

    DB::flushQueryLog();
    DB::enableQueryLog();

    $registry->exists($other->code);

    $queries = DB::getQueryLog();

    DB::disableQueryLog();

    expect($queries)->toBe([]);
});
