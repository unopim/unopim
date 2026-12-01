<?php

use Illuminate\Support\Facades\Exceptions;
use Webkul\Attribute\Support\ProductContext;
use Webkul\CalculatedAttribute\Expression\FormulaFunctions;
use Webkul\CalculatedAttribute\Expression\SafeExpressionLanguage;
use Webkul\CalculatedAttribute\Services\CalculatedValueResolver;
use Webkul\CalculatedAttribute\Services\FormulaCompiler;
use Webkul\CalculatedAttribute\Tests\Support\FakeCategoryPaths;
use Webkul\CalculatedAttribute\Tests\Support\InMemoryAttributeRegistry;

/**
 * Build a resolver over an in-memory attribute set and category tree.
 *
 * @param  array<string, array<string, mixed>>  $attributes
 * @param  array<string, array<string, mixed>>  $categories
 * @return array{0: CalculatedValueResolver, 1: InMemoryAttributeRegistry}
 */
function calcResolver(array $attributes, array $categories = []): array
{
    $registry = new InMemoryAttributeRegistry($attributes);

    $language = new SafeExpressionLanguage(new FormulaFunctions(new FakeCategoryPaths($categories)));

    $compiler = new FormulaCompiler($language, $registry);

    return [new CalculatedValueResolver($language, $compiler, $registry), $registry];
}

/**
 * The "Artikelfamilie" shape: Arbeitskleidung -> Anzug, localised.
 */
function calcCategoryTree(): array
{
    return [
        'arbeitskleidung' => ['parent' => null, 'names' => ['de_DE' => 'Arbeitskleidung']],
        'anzug'           => ['parent' => 'arbeitskleidung', 'names' => ['de_DE' => 'Anzug']],
    ];
}

it('concatenates two attributes with the configured separator', function (): void {
    [$resolver] = calcResolver([
        'manufacturer' => ['type' => 'text'],
        'mpn'          => ['type' => 'text'],
        'article_key'  => ['type' => 'calculated', 'formula' => "concat('-', manufacturer, mpn)"],
    ]);

    $product = new ProductContext(values: ['common' => ['manufacturer' => 'ACME', 'mpn' => 'X-1']]);

    expect($resolver->resolveOne('article_key', $product, 'default', 'de_DE'))->toBe('ACME-X-1');
});

it('drops empty parts instead of leaving a dangling separator', function (): void {
    [$resolver] = calcResolver([
        'manufacturer' => ['type' => 'text'],
        'mpn'          => ['type' => 'text'],
        'article_key'  => ['type' => 'calculated', 'formula' => "concat('-', manufacturer, mpn)"],
    ]);

    $missing = new ProductContext(values: ['common' => ['manufacturer' => 'ACME']]);
    $blank = new ProductContext(values: ['common' => ['manufacturer' => 'ACME', 'mpn' => '']]);
    $whitespace = new ProductContext(values: ['common' => ['manufacturer' => 'ACME', 'mpn' => '   ']]);

    expect($resolver->resolveOne('article_key', $missing, 'default', 'de_DE'))->toBe('ACME');
    expect($resolver->resolveOne('article_key', $blank, 'default', 'de_DE'))->toBe('ACME');
    expect($resolver->resolveOne('article_key', $whitespace, 'default', 'de_DE'))->toBe('ACME');
});

it('returns an empty string when every source value is missing', function (): void {
    [$resolver] = calcResolver([
        'manufacturer' => ['type' => 'text'],
        'mpn'          => ['type' => 'text'],
        'article_key'  => ['type' => 'calculated', 'formula' => "concat('-', manufacturer, mpn)"],
    ]);

    expect($resolver->resolveOne('article_key', new ProductContext, 'default', 'de_DE'))->toBe('');
});

it('keeps a literal zero, which is a value and not an absence', function (): void {
    [$resolver] = calcResolver([
        'stock' => ['type' => 'text'],
        'label' => ['type' => 'calculated', 'formula' => "concat('/', 'qty', stock)"],
    ]);

    $product = new ProductContext(values: ['common' => ['stock' => '0']]);

    expect($resolver->resolveOne('label', $product, 'default', 'de_DE'))->toBe('qty/0');
});

it('builds the category label path for the Artikelfamilie case', function (): void {
    [$resolver] = calcResolver([
        'artikelfamilie' => ['type' => 'calculated', 'formula' => "category_label_path('#')", 'per_locale' => true],
    ], calcCategoryTree());

    $product = new ProductContext(categories: ['anzug', 'arbeitskleidung']);

    expect($resolver->resolveOne('artikelfamilie', $product, 'default', 'de_DE'))
        ->toBe('Arbeitskleidung#Anzug');
});

it('builds the category code path when labels are not asked for', function (): void {
    [$resolver] = calcResolver([
        'path' => ['type' => 'calculated', 'formula' => "category_path('#')"],
    ], calcCategoryTree());

    $product = new ProductContext(categories: ['anzug']);

    expect($resolver->resolveOne('path', $product, 'default', 'de_DE'))
        ->toBe('arbeitskleidung#anzug');
});

it('yields an empty path for a product with no categories', function (): void {
    [$resolver] = calcResolver([
        'artikelfamilie' => ['type' => 'calculated', 'formula' => "category_label_path('#')"],
    ], calcCategoryTree());

    expect($resolver->resolveOne('artikelfamilie', new ProductContext, 'default', 'de_DE'))->toBe('');
});

it('falls back to the category code when the locale has no name', function (): void {
    [$resolver] = calcResolver([
        'artikelfamilie' => ['type' => 'calculated', 'formula' => "category_label_path('#')"],
    ], calcCategoryTree());

    $product = new ProductContext(categories: ['anzug']);

    expect($resolver->resolveOne('artikelfamilie', $product, 'default', 'fr_FR'))
        ->toBe('arbeitskleidung#anzug');
});

it('reads each referenced attribute from its own scope', function (): void {
    [$resolver] = calcResolver([
        'plain'     => ['type' => 'text'],
        'localised' => ['type' => 'text', 'per_locale' => true],
        'channeled' => ['type' => 'text', 'per_channel' => true],
        'both'      => ['type' => 'text', 'per_locale' => true, 'per_channel' => true],
        'combined'  => ['type' => 'calculated', 'formula' => "concat('|', plain, localised, channeled, both)"],
    ]);

    $product = new ProductContext(values: [
        'common'                  => ['plain' => 'C'],
        'locale_specific'         => ['de_DE' => ['localised' => 'L']],
        'channel_specific'        => ['default' => ['channeled' => 'K']],
        'channel_locale_specific' => ['default' => ['de_DE' => ['both' => 'B']]],
    ]);

    expect($resolver->resolveOne('combined', $product, 'default', 'de_DE'))->toBe('C|L|K|B');
});

it('evaluates the same formula differently per locale', function (): void {
    [$resolver] = calcResolver([
        'name'  => ['type' => 'text', 'per_locale' => true],
        'label' => ['type' => 'calculated', 'formula' => 'name', 'per_locale' => true],
    ]);

    $product = new ProductContext(values: [
        'locale_specific' => [
            'de_DE' => ['name' => 'Anzug'],
            'en_US' => ['name' => 'Suit'],
        ],
    ]);

    expect($resolver->resolveOne('label', $product, 'default', 'de_DE'))->toBe('Anzug');
    expect($resolver->resolveOne('label', $product, 'default', 'en_US'))->toBe('Suit');
});

it('exposes the system variables', function (): void {
    [$resolver] = calcResolver([
        'ident' => ['type' => 'calculated', 'formula' => "concat('/', sku, family, channel, locale)"],
    ]);

    $product = new ProductContext(sku: 'SKU-1', family: 'default');

    expect($resolver->resolveOne('ident', $product, 'web', 'de_DE'))->toBe('SKU-1/default/web/de_DE');
});

it('supports fallbacks, conditionals and arithmetic', function (): void {
    [$resolver, $registry] = calcResolver([
        'short' => ['type' => 'text'],
        'long'  => ['type' => 'text'],
        'price' => ['type' => 'text'],
        'out'   => ['type' => 'calculated', 'formula' => 'coalesce(short, long)'],
    ]);

    $product = new ProductContext(values: ['common' => ['long' => 'fallback', 'price' => '10']]);

    expect($resolver->resolveOne('out', $product, 'default', 'de_DE'))->toBe('fallback');

    $registry->define('out', ['type' => 'calculated', 'formula' => "if(is_empty(short), 'none', short)"]);
    expect($resolver->resolveOne('out', $product, 'default', 'de_DE'))->toBe('none');

    $registry->define('out', ['type' => 'calculated', 'formula' => 'round(price * 1.19, 2)']);
    expect($resolver->resolveOne('out', $product, 'default', 'de_DE'))->toBe(11.9);
});

it('formats dates', function (): void {
    [$resolver] = calcResolver([
        'released' => ['type' => 'date'],
        'period'   => ['type' => 'calculated', 'formula' => "date_format(released, 'Y-m')"],
    ]);

    $product = new ProductContext(values: ['common' => ['released' => '2026-03-07']]);

    expect($resolver->resolveOne('period', $product, 'default', 'de_DE'))->toBe('2026-03');
});

it('returns an empty value rather than failing on an unparseable date', function (): void {
    [$resolver] = calcResolver([
        'released' => ['type' => 'date'],
        'period'   => ['type' => 'calculated', 'formula' => "date_format(released, 'Y-m')"],
    ]);

    $product = new ProductContext(values: ['common' => ['released' => 'not a date']]);

    expect($resolver->resolveOne('period', $product, 'default', 'de_DE'))->toBeNull();
});

it('resolves a calculated attribute that builds on another one', function (): void {
    [$resolver] = calcResolver([
        'manufacturer' => ['type' => 'text'],
        'mpn'          => ['type' => 'text'],
        'article_key'  => ['type' => 'calculated', 'formula' => "concat('-', manufacturer, mpn)"],
        'export_key'   => ['type' => 'calculated', 'formula' => "upper(concat('/', 'DE', article_key))"],
    ]);

    $product = new ProductContext(values: ['common' => ['manufacturer' => 'acme', 'mpn' => 'x-1']]);

    expect($resolver->resolveOne('export_key', $product, 'default', 'de_DE'))->toBe('DE/ACME-X-1');
});

it('flattens an array value the way the exporter does', function (): void {
    [$resolver] = calcResolver([
        'tags' => ['type' => 'multiselect'],
        'flat' => ['type' => 'calculated', 'formula' => "join('+', tags)"],
    ]);

    $product = new ProductContext(values: ['common' => ['tags' => ['red', 'blue']]]);

    expect($resolver->resolveOne('flat', $product, 'default', 'de_DE'))->toBe('red+blue');
});

it('returns null for an attribute that is not calculated', function (): void {
    [$resolver] = calcResolver(['plain' => ['type' => 'text']]);

    $product = new ProductContext(values: ['common' => ['plain' => 'value']]);

    expect($resolver->resolveOne('plain', $product, 'default', 'de_DE'))->toBeNull();
});

it('degrades to an empty value when a stored formula no longer compiles', function (): void {
    [$resolver] = calcResolver([
        'broken' => ['type' => 'calculated', 'formula' => 'deleted_attribute_code'],
    ]);

    expect($resolver->resolveOne('broken', new ProductContext, 'default', 'de_DE'))->toBeNull();
});

it('reports a formula that no longer compiles instead of swallowing it', function (): void {
    Exceptions::fake();

    [$resolver] = calcResolver([
        'broken' => ['type' => 'calculated', 'formula' => 'deleted_attribute_code'],
    ]);

    $resolver->resolveOne('broken', new ProductContext, 'default', 'de_DE');

    Exceptions::assertReported(fn (RuntimeException $throwable): bool => str_contains(
        $throwable->getMessage(),
        'Calculated attribute "broken" could not be evaluated'
    ));
});

it('reports a broken formula once per process, not once per product', function (): void {
    Exceptions::fake();

    [$resolver] = calcResolver([
        'broken' => ['type' => 'calculated', 'formula' => 'deleted_attribute_code'],
    ]);

    foreach (range(1, 25) as $index) {
        $resolver->resolveOne('broken', new ProductContext(sku: 'SKU-'.$index), 'default', 'de_DE');
    }

    Exceptions::assertReportedCount(1);
});

it('clamps a padding length that would otherwise exhaust memory', function (): void {
    [$resolver] = calcResolver([
        'padded' => ['type' => 'calculated', 'formula' => "pad_left(sku, 2000000000, '0')"],
    ]);

    $value = $resolver->resolveOne('padded', new ProductContext(sku: 'A'), 'default', 'de_DE');

    expect(mb_strlen((string) $value))->toBe(FormulaFunctions::MAX_LENGTH);
});

it('pads normally below the limit', function (): void {
    [$resolver] = calcResolver([
        'padded' => ['type' => 'calculated', 'formula' => "pad_left(sku, 5, '0')"],
    ]);

    expect($resolver->resolveOne('padded', new ProductContext(sku: '42'), 'default', 'de_DE'))
        ->toBe('00042');
});

it('merges computed values into the scope each attribute declares', function (): void {
    [$resolver] = calcResolver([
        'sku_upper' => ['type' => 'calculated', 'formula' => 'upper(sku)'],
        'localised' => ['type' => 'calculated', 'formula' => 'lower(sku)', 'per_locale' => true],
    ]);

    $product = new ProductContext(sku: 'Ab-1');

    $merged = $resolver->mergeInto(['common' => ['kept' => 'yes']], $product, 'default', 'de_DE');

    expect($merged['common']['kept'])->toBe('yes');
    expect($merged['common']['sku_upper'])->toBe('AB-1');
    expect($merged['locale_specific']['de_DE']['localised'])->toBe('ab-1');
});

/**
 * A resolver that records each attribute it actually evaluates, so the tests
 * can tell a computed value from one reused out of the memo.
 */
function calcCountingResolver(array $attributes): CalculatedValueResolver
{
    $registry = new InMemoryAttributeRegistry($attributes);

    $language = new SafeExpressionLanguage(new FormulaFunctions(new FakeCategoryPaths));

    return new class($language, new FormulaCompiler($language, $registry), $registry) extends CalculatedValueResolver
    {
        /** @var array<int, string> */
        public array $evaluated = [];

        protected function evaluate(
            string $code,
            ProductContext $product,
            ?string $channel,
            ?string $locale,
            array &$resolved,
            int $depth,
        ): mixed {
            if (! array_key_exists($code, $resolved)) {
                $this->evaluated[] = $code;
            }

            return parent::evaluate($code, $product, $channel, $locale, $resolved, $depth);
        }
    };
}

it('evaluates an unscoped attribute once across every channel and locale', function (): void {
    $resolver = calcCountingResolver([
        'common_key' => ['type' => 'calculated', 'formula' => 'upper(sku)'],
        'per_locale' => ['type' => 'calculated', 'formula' => "concat('-', common_key, locale)", 'per_locale' => true],
    ]);

    $scopes = $resolver->resolveScopes(
        new ProductContext(sku: 'ab'),
        ['default' => ['de_DE', 'en_US'], 'print' => ['de_DE', 'en_US']],
    );

    expect($scopes['print']['en_US'])->toBe(['common_key' => 'AB', 'per_locale' => 'AB-en_US'])
        ->and($scopes['default']['de_DE']['per_locale'])->toBe('AB-de_DE')
        ->and(array_count_values($resolver->evaluated))->toBe(['common_key' => 1, 'per_locale' => 2]);
});

it('derives only the requested codes, plus what they read', function (): void {
    $resolver = calcCountingResolver([
        'base'     => ['type' => 'calculated', 'formula' => 'upper(sku)'],
        'wanted'   => ['type' => 'calculated', 'formula' => "concat('-', base, 'x')"],
        'unwanted' => ['type' => 'calculated', 'formula' => 'lower(sku)'],
    ]);

    $scopes = $resolver->resolveScopes(new ProductContext(sku: 'ab'), ['default' => ['en_US']], ['wanted', 'sku']);

    expect($scopes['default']['en_US'])->toBe(['wanted' => 'AB-x'])
        ->and($resolver->evaluated)->not->toContain('unwanted');
});

it('derives nothing when no requested code is calculated', function (): void {
    $resolver = calcCountingResolver([
        'calc' => ['type' => 'calculated', 'formula' => 'upper(sku)'],
    ]);

    expect($resolver->resolveScopes(new ProductContext(sku: 'ab'), ['default' => ['en_US']], ['sku', 'name']))->toBe([])
        ->and($resolver->evaluated)->toBe([]);
});

it('evaluates an unscoped attribute per row when its formula varies by scope', function (array $attributes, array $expected): void {
    $resolver = calcCountingResolver($attributes);

    $product = new ProductContext(
        sku: 'ab',
        values: ['locale_specific' => ['de_DE' => ['name' => 'Anzug'], 'en_US' => ['name' => 'Suit']]],
    );

    $scopes = $resolver->resolveScopes($product, ['default' => ['de_DE', 'en_US']]);

    expect($scopes['default']['de_DE']['label'])->toBe($expected['de_DE'])
        ->and($scopes['default']['en_US']['label'])->toBe($expected['en_US']);
})->with([
    'reads locale' => [
        ['label' => ['type' => 'calculated', 'formula' => "concat('-', sku, locale)"]],
        ['de_DE' => 'ab-de_DE', 'en_US' => 'ab-en_US'],
    ],
    'reads a per-locale attribute' => [
        ['name' => ['type' => 'text', 'per_locale' => true], 'label' => ['type' => 'calculated', 'formula' => 'upper(name)']],
        ['de_DE' => 'ANZUG', 'en_US' => 'SUIT'],
    ],
    'reads one transitively' => [
        [
            'name'  => ['type' => 'text', 'per_locale' => true],
            'inner' => ['type' => 'calculated', 'formula' => 'lower(name)'],
            'label' => ['type' => 'calculated', 'formula' => 'upper(inner)'],
        ],
        ['de_DE' => 'ANZUG', 'en_US' => 'SUIT'],
    ],
]);

it('treats a locale-dependent category function as varying by locale', function (): void {
    $registry = new InMemoryAttributeRegistry([
        'path' => ['type' => 'calculated', 'formula' => "category_label_path('/')"],
    ]);

    $language = new SafeExpressionLanguage(new FormulaFunctions(new FakeCategoryPaths([
        'suits' => ['parent' => null, 'names' => ['de_DE' => 'Anzüge', 'en_US' => 'Suits']],
    ])));

    $resolver = new CalculatedValueResolver($language, new FormulaCompiler($language, $registry), $registry);

    $scopes = $resolver->resolveScopes(new ProductContext(categories: ['suits']), ['default' => ['de_DE', 'en_US']]);

    expect($scopes['default']['de_DE']['path'])->toBe('Anzüge')
        ->and($scopes['default']['en_US']['path'])->toBe('Suits');
});

it('reports a chain deeper than the nesting limit instead of rendering it blank silently', function (): void {
    Exceptions::fake();

    $attributes = ['level0' => ['type' => 'calculated', 'formula' => 'upper(sku)']];

    foreach (range(1, 20) as $level) {
        $attributes["level{$level}"] = ['type' => 'calculated', 'formula' => 'lower(level'.($level - 1).')'];
    }

    [$resolver] = calcResolver($attributes);

    expect($resolver->resolveOne('level20', new ProductContext(sku: 'ab'), 'default', 'de_DE'))->toBe('');

    Exceptions::assertReported(fn (RuntimeException $throwable): bool => $throwable->getPrevious() instanceof LengthException
        && str_contains($throwable->getMessage(), 'nested deeper than 16 levels'));
});
