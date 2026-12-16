<?php

namespace Webkul\DebugBar\DataCollector;

use DebugBar\DataCollector\AssetProvider;
use DebugBar\DataCollector\DataCollector;
use DebugBar\DataCollector\DataCollectorInterface;
use DebugBar\DataCollector\Renderable;
use DebugBar\DataCollector\Resettable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Konekt\Concord\Facades\Concord;

/**
 * Groups the models, views and queries of the current request by Concord module.
 *
 * The collector only stores data; DebugBarServiceProvider registers the listeners once per
 * worker and feeds the collector of the enabled debugbar, so nothing is recorded while the
 * bar is off and nothing survives the reset between Octane requests.
 */
class ModuleCollector extends DataCollector implements AssetProvider, DataCollectorInterface, Renderable, Resettable
{
    public $models = [];

    public $views = [];

    public $queries = [];

    public $count = 0;

    /**
     * Count the models retrieved by an `eloquent.retrieved` event.
     *
     * @param  array<int, Model|null>  $models
     */
    public function recordModels(array $models): void
    {
        foreach (array_filter($models) as $model) {
            $class = $model::class;
            $this->models[$class] = ($this->models[$class] ?? 0) + 1;
            $this->count++;
        }
    }

    /**
     * Record a view that is being composed.
     */
    public function recordView(View $view): void
    {
        $this->views[] = $this->trimViewName($view->getName(), $view->getPath());
    }

    /**
     * Record an executed query with its bindings inlined.
     */
    public function recordQuery(QueryExecuted $query): void
    {
        $this->queries[] = [
            'sql'          => $this->addQueryBindings($query),
            'duration'     => $query->time,
            'duration_str' => $this->getDataFormatter()->formatDuration($query->time / 1000),
            'connection'   => $query->connection->getDatabaseName(),
        ];
    }

    /**
     * Clear everything collected so a long-running worker starts each request empty.
     */
    public function reset(): void
    {
        $this->models = [];
        $this->views = [];
        $this->queries = [];
        $this->count = 0;
    }

    /**
     * @param  QueryExecuted  $query
     * @return string
     */
    public function addQueryBindings($query)
    {
        $sql = $query->sql;

        $bindings = $this->checkBindings($query->connection->prepareBindings($query->bindings));

        if (! empty($bindings)) {
            foreach ($bindings as $key => $binding) {
                $regex = is_numeric($key)
                    ? "/\?(?=(?:[^'\\\']*'[^'\\\']*')*[^'\\\']*$)/"
                    : "/:{$key}(?=(?:[^'\\\']*'[^'\\\']*')*[^'\\\']*$)/";

                if (
                    ! is_int($binding)
                    && ! is_float($binding)
                ) {
                    $binding = $query->connection->getPdo()->quote($binding ?? '');
                }

                $sql = preg_replace($regex, $binding, (string) $sql, 1);
            }
        }

        return $sql;
    }

    /**
     * Check bindings for illegal (non UTF-8) strings, like Binary data.
     *
     * @param  array  $bindings
     * @return mixed
     */
    public function checkBindings($bindings)
    {
        foreach ($bindings as &$binding) {
            if (
                is_string($binding)
                && ! mb_check_encoding($binding, 'UTF-8')
            ) {
                $binding = '[BINARY DATA]';
            }
        }

        return $bindings;
    }

    /**
     * @param  string  $name
     * @param  string  $path
     * @return string
     */
    public function trimViewName($name, $path)
    {
        if ($path) {
            $path = ltrim(str_replace(base_path(), '', realpath($path)), '/');
        }

        return $path !== '' && $path !== '0' ? sprintf('%s (%s)', $name, $path) : $name;
    }

    /**
     * {@inheritdoc}
     */
    public function collect(): array
    {
        $modules = [];

        foreach (Concord::getModules() as $module) {
            $models = $this->getModels($module->getNamespaceRoot());

            $views = $this->getTemplates($module->getNamespaceRoot());

            $queries = $this->getQueries($module->getNamespaceRoot());

            if (
                count($models)
                || count($views)
                || count($queries)
            ) {
                $modules[] = [
                    'name'    => $module->getNamespaceRoot(),
                    'models'  => $models,
                    'views'   => $views,
                    'queries' => $queries,
                ];
            }
        }

        return [
            'count'   => count($modules),
            'modules' => $modules,
            'labels'  => trans('core::app.debugbar'),
        ];
    }

    /**
     * @param  string  $classNamespace
     */
    public function getModels($classNamespace): array
    {
        $models = [];

        foreach ($this->models as $model => $count) {
            if (str_contains((string) $model, $classNamespace.'\\')) {
                $models[] = $model.' ('.$count.')';
            }
        }

        return $models;
    }

    /**
     * @param  string  $classNamespace
     */
    public function getTemplates($classNamespace): array
    {
        $viewNamespace = Str::lower(class_basename($classNamespace));

        $classNamespace = str_replace('\\', '/', $classNamespace).'/';

        $views = [];

        foreach ($this->views as $view) {
            if (str_contains((string) $view, $classNamespace)) {
                $views[] = $view;
            } elseif (str_contains((string) $view, 'resources/themes/'.$viewNamespace.'/')) {
                $views[] = $view;
            } elseif (str_contains((string) $view, 'resources/admin-themes/'.$viewNamespace.'/')) {
                $views[] = $view;
            } elseif (str_contains((string) $view, 'resources/vendor/views/'.$viewNamespace.'/')) {
                $views[] = $view;
            }
        }

        return $views;
    }

    /**
     * @param  string  $classNamespace
     */
    public function getQueries($classNamespace): array
    {
        $moduleTables = $this->getDatabaseTables($classNamespace);

        $queries = [];

        foreach ($this->queries as $query) {
            $sqlParts = explode(' ', str_replace('`', '', $query['sql']));

            $tableName = $sqlParts[array_search('from', $sqlParts) + 1];

            if (in_array($tableName, $moduleTables)) {
                $queries[] = $query;
            }
        }

        return $queries;
    }

    /**
     * @param  string  $classNamespace
     */
    public function getDatabaseTables($classNamespace): array
    {
        $tables = [];

        foreach (Concord::getModelBindings() as $model) {
            if (str_contains($model, $classNamespace.'\\')) {
                $tables[] = resolve($model)->getTable();
            }
        }

        return $tables;
    }

    /**
     * {@inheritDoc}
     */
    public function getName(): string
    {
        return 'modules';
    }

    /**
     * {@inheritDoc}
     */
    public function getWidgets(): array
    {
        return [
            'modules'       => [
                'icon'    => 'box',
                'widget'  => 'PhpDebugBar.Widgets.ModulesWidget',
                'map'     => 'modules',
                'default' => '[]',
            ],

            'modules:badge' => [
                'map'     => 'modules.count',
                'default' => 0,
            ],
        ];
    }

    public function getAssets(): array
    {
        return [
            'base_path' => __DIR__.'/../Resources/',
            'base_url'  => __DIR__.'/../Resources/',
            'css'       => 'widgets/modules/widget.css',
            'js'        => 'widgets/modules/widget.js',
        ];
    }
}
