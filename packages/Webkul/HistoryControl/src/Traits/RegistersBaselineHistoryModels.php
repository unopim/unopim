<?php

namespace Webkul\HistoryControl\Traits;

use Webkul\HistoryControl\Services\BaselineHistory;

trait RegistersBaselineHistoryModels
{
    /**
     * Register the models listed in a package file for a baseline history version.
     *
     * The service also receives them directly because a cached configuration skips mergeConfigFrom.
     */
    protected function registerBaselineHistoryModels(string $path): void
    {
        $this->mergeConfigFrom($path, 'history.baseline_models');

        $this->callAfterResolving(BaselineHistory::class, function (BaselineHistory $baselineHistory) use ($path): void {
            $baselineHistory->addModels(require $path);
        });
    }
}
