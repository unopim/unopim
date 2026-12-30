<?php

namespace Webkul\AiAgent\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Contracts\Tool;
use Webkul\AiAgent\Chat\AgentRunner;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\ExtensionRegistry;
use Webkul\AiAgent\Chat\GovernedWriteTool;
use Webkul\AiAgent\Chat\ResultRendererRegistry;
use Webkul\AiAgent\Chat\ToolRegistry;
use Webkul\AiAgent\Console\Commands\CatalogQualityMonitor;
use Webkul\AiAgent\Console\Commands\CleanupTempFiles;
use Webkul\AiAgent\Console\Commands\IndexProductEmbeddings;
use Webkul\AiAgent\Contracts\AgentServiceContract;
use Webkul\AiAgent\Contracts\PromptBuilderContract;
use Webkul\AiAgent\Listeners\ProductEventListener;
use Webkul\AiAgent\Observers\AdminMemoryObserver;
use Webkul\AiAgent\Observers\ProductEmbeddingObserver;
use Webkul\AiAgent\Repositories\ProposalRepository;
use Webkul\AiAgent\Services\AgentService;
use Webkul\AiAgent\Services\ChangesetRecorder;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\AiAgent\Services\ImageToProductService;
use Webkul\AiAgent\Services\ProductWriterService;
use Webkul\AiAgent\Services\PromptBuilder;
use Webkul\AiAgent\Services\VectorStore\ProductEmbeddingDocumentBuilder;
use Webkul\AiAgent\Services\VectorStore\ProductEmbeddingIndex;
use Webkul\AiAgent\Services\VisionService;
use Webkul\Product\Models\Product as Products;
use Webkul\User\Models\AdminProxy;

class AiAgentServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Routes — Route::middleware('web')->group() — NOT loadRoutesFrom()
        Route::middleware('web')->group(
            __DIR__.'/../../Routes/ai-agent-routes.php'
        );

        // Views
        $this->loadViewsFrom(__DIR__.'/../../Resources/views', 'ai-agent');

        // Translations
        $this->loadTranslationsFrom(__DIR__.'/../../Resources/lang', 'ai-agent');

        // Migrations — Database/Migration/ (singular)
        $this->loadMigrationsFrom([__DIR__.'/../../Database/Migration', __DIR__.'/../Database/Migrations']);

        // Inject the global AI chat widget only when Agentic PIM is enabled
        Event::listen('unopim.admin.layout.content.after', function ($viewRenderEventManager): void {
            if (auth()->guard('admin')->check() && core()->getConfigData('general.magic_ai.agentic_pim.enabled')) {
                $viewRenderEventManager->addTemplate('ai-agent::components.chat-widget');
            }
        });

        // Auto-enrichment: listen for product creation events
        Event::listen('catalog.product.create.after', [ProductEventListener::class, 'afterCreate']);

        // Vector store: keep product embeddings in sync (gated inside the observer)
        Products::observe(ProductEmbeddingObserver::class);
        Products::observe(ChangesetRecorder::class);

        AdminProxy::observe(AdminMemoryObserver::class);

        // Register console commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                CatalogQualityMonitor::class,
                CleanupTempFiles::class,
                IndexProductEmbeddings::class,
            ]);

            $this->app->booted(function (): void {
                $this->app->make(Schedule::class)
                    ->command('ai-agent:quality-monitor')
                    ->dailyAt('03:00')
                    ->onOneServer()
                    ->withoutOverlapping()
                    ->runInBackground();
            });
        }
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->scoped(ChangesetRecorder::class);
        $this->app->singleton(ExtensionRegistry::class);
        $this->app->singleton(ResultRendererRegistry::class);
        $this->app->register(ModuleServiceProvider::class);

        $this->registerConfig();
        $this->registerBindings();
    }

    /**
     * Register config files.
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../Config/ai-agent.php', 'ai-agent');
        $this->mergeConfigFrom(__DIR__.'/../../Config/acl.php', 'acl');
        $this->mergeConfigFrom(__DIR__.'/../../Config/menu.php', 'menu.admin');
        $this->mergeConfigFrom(__DIR__.'/../../Config/exporters.php', 'exporters');
        $this->mergeConfigFrom(__DIR__.'/../../Config/quick_exporters.php', 'quick_exporters');
        $this->mergeConfigFrom(__DIR__.'/../../Config/importers.php', 'importers');
    }

    /**
     * Register contract bindings.
     */
    protected function registerBindings(): void
    {
        $this->app->bind(AgentServiceContract::class, AgentService::class);
        $this->app->bind(PromptBuilderContract::class, PromptBuilder::class);

        $this->app->scoped(VisionService::class);
        $this->app->scoped(EnrichmentService::class);
        $this->app->scoped(ProductWriterService::class);
        $this->app->scoped(ImageToProductService::class);

        // Vector store services (stateless, safe as singletons under Octane)
        $this->app->singleton(ProductEmbeddingIndex::class);
        $this->app->singleton(ProductEmbeddingDocumentBuilder::class);

        // Agent tool calling infrastructure — populated from the ai-agent.tools
        // config map so packages can add/override/disable tools declaratively.
        $this->app->singleton(ToolRegistry::class, function ($app): ToolRegistry {
            $registry = new ToolRegistry;

            foreach ($app['config']->get('ai-agent.tools', []) as $class => $metadata) {
                if (! ($metadata['enabled'] ?? true)) {
                    continue;
                }

                $registry->register($app->make($class), $metadata);
            }

            $registry->decorate(fn (Tool $tool, ChatContext $context, array $metadata): Tool => $metadata['write']
                ? new GovernedWriteTool($tool, $context, app(ProposalRepository::class), app(ChangesetRecorder::class))
                : $tool);

            return $registry;
        });

        $this->app->singleton(AgentRunner::class);
    }
}
