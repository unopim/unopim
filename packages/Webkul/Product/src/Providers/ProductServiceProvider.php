<?php

namespace Webkul\Product\Providers;

use Illuminate\Foundation\AliasLoader;
use Illuminate\Support\ServiceProvider;
use Webkul\HistoryControl\Traits\RegistersBaselineHistoryModels;
use Webkul\Product\Console\RenderTemplatesCommand;
use Webkul\Product\Console\ResyncVariantsCommand;
use Webkul\Product\Console\StripRedundantVariantValuesCommand;
use Webkul\Product\Contracts\DisplayImageResolver;
use Webkul\Product\Contracts\ProductValuesRenderer as ProductValuesRendererContract;
use Webkul\Product\Contracts\TemplateRenderer as TemplateRendererContract;
use Webkul\Product\Contracts\TemplateValidator as TemplateValidatorContract;
use Webkul\Product\Contracts\VariantStructurePlanner as VariantStructurePlannerContract;
use Webkul\Product\Contracts\VariantValueResolver as VariantValueResolverContract;
use Webkul\Product\Contracts\VariantWalker as VariantWalkerContract;
use Webkul\Product\Facades\ProductImage as ProductImageFacade;
use Webkul\Product\Facades\ProductVideo as ProductVideoFacade;
use Webkul\Product\Facades\ValueSetter as ProductValueSetter;
use Webkul\Product\Filter\Database\BooleanFilter as DatabaseBooleanFilter;
use Webkul\Product\Filter\Database\DateFilter as DatabaseDateFilter;
use Webkul\Product\Filter\Database\PriceFilter as DatabasePriceFilter;
use Webkul\Product\Filter\Database\Property\CategoryFilter as DatabaseCategoryFilter;
use Webkul\Product\Filter\Database\Property\CompletenessFilter as DatabaseCompletenessFilter;
use Webkul\Product\Filter\Database\Property\DateTimeFilter as DatabaseDateTimeFilter;
use Webkul\Product\Filter\Database\Property\FamilyFilter as DatabaseFamilyFilter;
use Webkul\Product\Filter\Database\Property\IdFilter as DatabaseIdFilter;
use Webkul\Product\Filter\Database\Property\ListingViewFilter as DatabaseListingViewFilter;
use Webkul\Product\Filter\Database\Property\ParentFilter as DatabaseParentFilter;
use Webkul\Product\Filter\Database\Property\SkuFilter as DatabaseSkuFilter;
use Webkul\Product\Filter\Database\Property\StatusFilter as DatabaseStatusFilter;
use Webkul\Product\Filter\Database\Property\TypeFilter as DatabaseTypeFilter;
use Webkul\Product\Filter\Database\TextFilter as DatabaseTextFilter;
use Webkul\Product\Filter\ElasticSearch\BooleanFilter as ElasticSearchBooleanFilter;
use Webkul\Product\Filter\ElasticSearch\DateFilter as ElasticSearchDateFilter;
use Webkul\Product\Filter\ElasticSearch\DateTimeFilter as ElasticSearchDateTimeAttributeFilter;
use Webkul\Product\Filter\ElasticSearch\DefaultFilter as ElasticSearchDefaultFilter;
use Webkul\Product\Filter\ElasticSearch\OptionFilter as ElasticSearchOptionFilter;
use Webkul\Product\Filter\ElasticSearch\PriceFilter as ElasticSearchPriceFilter;
use Webkul\Product\Filter\ElasticSearch\Property\CategoryFilter as ElasticSearchCategoryFilter;
use Webkul\Product\Filter\ElasticSearch\Property\CompletenessFilter as ElasticSearchCompletenessFilter;
use Webkul\Product\Filter\ElasticSearch\Property\DateTimeFilter as ElasticSearchDateTimeFilter;
use Webkul\Product\Filter\ElasticSearch\Property\FamilyFilter as ElasticSearchFamilyFilter;
use Webkul\Product\Filter\ElasticSearch\Property\IdFilter as ElasticSearchIdFilter;
use Webkul\Product\Filter\ElasticSearch\Property\ListingViewFilter as ElasticSearchListingViewFilter;
use Webkul\Product\Filter\ElasticSearch\Property\ParentFilter as ElasticSearchParentFilter;
use Webkul\Product\Filter\ElasticSearch\Property\SkuFilter as ElasticSearchSkuFilter;
use Webkul\Product\Filter\ElasticSearch\Property\StatusFilter as ElasticSearchStatusFilter;
use Webkul\Product\Filter\ElasticSearch\Property\TypeFilter as ElasticSearchTypeFilter;
use Webkul\Product\Filter\ElasticSearch\TextFilter as ElasticSearchTextFilter;
use Webkul\Product\ListingViews\ListingViewRegistry;
use Webkul\Product\Models\ProductProxy;
use Webkul\Product\Observers\ProductObserver;
use Webkul\Product\Observers\RenderedValueObserver;
use Webkul\Product\ProductImage;
use Webkul\Product\ProductVideo;
use Webkul\Product\Services\ProductDisplayImage;
use Webkul\Product\Services\ProductValueMapper;
use Webkul\Product\Services\VariantStructurePlanner;
use Webkul\Product\Services\VariantValueResolver;
use Webkul\Product\Services\VariantWalker;
use Webkul\Product\Templates\Filters\FilterRegistry;
use Webkul\Product\Templates\ProductValuesRenderer;
use Webkul\Product\Templates\TemplateRenderer;
use Webkul\Product\Templates\TemplateValidator;
use Webkul\Product\ValueSetter;

class ProductServiceProvider extends ServiceProvider
{
    use RegistersBaselineHistoryModels;

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        include __DIR__.'/../Http/helpers.php';

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'product');

        $this->app->register(EventServiceProvider::class);

        ProductProxy::observe(ProductObserver::class);

        ProductProxy::observe(RenderedValueObserver::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                StripRedundantVariantValuesCommand::class,
                ResyncVariantsCommand::class,
                RenderTemplatesCommand::class,
            ]);
        }
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->registerBaselineHistoryModels(__DIR__.'/../Config/history_baseline.php');

        $this->registerConfig();

        $this->registerFacades();

        $this->registerTags();

        $this->registerBindings();
    }

    /**
     * Register overridable service bindings.
     */
    protected function registerBindings(): void
    {
        // Bound (fresh per resolve), not scoped: the per-product memo must not survive a same-request mutation.
        $this->app->bind(VariantValueResolverContract::class, VariantValueResolver::class);
        $this->app->bind(VariantStructurePlannerContract::class, VariantStructurePlanner::class);
        $this->app->bind(VariantWalkerContract::class, VariantWalker::class);
        $this->app->bind(DisplayImageResolver::class, ProductDisplayImage::class);
        $this->app->bind(TemplateRendererContract::class, TemplateRenderer::class);
        $this->app->bind(TemplateValidatorContract::class, TemplateValidator::class);
        $this->app->bind(ProductValuesRendererContract::class, ProductValuesRenderer::class);
        $this->app->singleton(FilterRegistry::class);
        $this->app->scoped(ListingViewRegistry::class);
    }

    /**
     * Register configuration.
     */
    public function registerConfig(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/product_types.php', 'product_types');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/products.php', 'products');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/association_field_types.php', 'association_field_types');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/product_editor.php', 'product_editor');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/product_display_image.php', 'product_display_image');
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/product_listing_views.php', 'product_listing_views');

    }

    /**
     * Register Bouncer as a singleton.
     */
    protected function registerFacades(): void
    {
        /**
         * Product image.
         */
        $loader = AliasLoader::getInstance();

        $loader->alias('product_image', ProductImageFacade::class);

        $this->app->singleton('product_image', fn () => app()->make(ProductImage::class));

        /**
         * Product video.
         */
        $loader->alias('product_video', ProductVideoFacade::class);

        $this->app->singleton('product_video', fn () => app()->make(ProductVideo::class));

        /**
         * Product Values setter
         */
        $loader->alias('value_setter', ProductValueSetter::class);

        $this->app->singleton('value_setter', fn () => app()->make(ValueSetter::class));

        /**
         * Product value mapper
         */
        $this->app->singleton('product_value_mapper', fn ($app): ProductValueMapper => new ProductValueMapper);
    }

    protected function registerTags(): void
    {
        $this->app->tag([
            ElasticSearchTextFilter::class,
            ElasticSearchBooleanFilter::class,
            ElasticSearchDateFilter::class,
            ElasticSearchDateTimeAttributeFilter::class,
            ElasticSearchPriceFilter::class,
            ElasticSearchOptionFilter::class,
            ElasticSearchDefaultFilter::class,
        ], 'unopim.elasticsearch.attribute.filters');

        $this->app->tag([
            ElasticSearchTypeFilter::class,
            ElasticSearchStatusFilter::class,
            ElasticSearchIdFilter::class,
            ElasticSearchFamilyFilter::class,
            ElasticSearchSkuFilter::class,
            ElasticSearchDateTimeFilter::class,
            ElasticSearchParentFilter::class,
            ElasticSearchCompletenessFilter::class,
            ElasticSearchCategoryFilter::class,
            ElasticSearchListingViewFilter::class,
        ], 'unopim.elasticsearch.product.property.filters');

        $this->app->tag([
            DatabaseTextFilter::class,
            DatabaseBooleanFilter::class,
            DatabaseDateFilter::class,
            DatabasePriceFilter::class,
        ], 'unopim.database.attribute.filters');

        $this->app->tag([
            DatabaseFamilyFilter::class,
            DatabaseIdFilter::class,
            DatabaseSkuFilter::class,
            DatabaseStatusFilter::class,
            DatabaseTypeFilter::class,
            DatabaseParentFilter::class,
            DatabaseDateTimeFilter::class,
            DatabaseCompletenessFilter::class,
            DatabaseCategoryFilter::class,
            DatabaseListingViewFilter::class,
        ], 'unopim.database.product.property.filters');
    }
}
