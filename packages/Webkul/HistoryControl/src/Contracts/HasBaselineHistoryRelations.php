<?php

namespace Webkul\HistoryControl\Contracts;

interface HasBaselineHistoryRelations
{
    /**
     * Get the relations, dot-nesting allowed, whose records are filed under this model's history
     * and belong in its baseline version.
     *
     * @return array<int, string>
     */
    public function historyBaselineRelations(): array;
}
