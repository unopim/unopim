<?php

namespace Webkul\Installer\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Webkul\HistoryControl\Services\BaselineHistory;

#[Description('Give seeded and imported records without history their first history version')]
#[Signature('unopim:history:baseline')]
class RecordBaselineHistory extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BaselineHistory $baselineHistory): int
    {
        $this->info(trans('installer::app.history-baseline.recorded', [
            'count' => $baselineHistory->recordMissing(),
        ]));

        return self::SUCCESS;
    }
}
