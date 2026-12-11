<?php

namespace Webkul\SmartImport\Jobs;

use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\Archive;
use Webkul\SmartImport\Media\SheetPictures;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunAnalyser;

class AnalyseRun extends RunJob
{
    public function __construct(SmartImportRun $run, public ?string $sheet = null)
    {
        parent::__construct($run);
    }

    protected function work(): void
    {
        $this->run->update(['state' => RunState::Analysing, 'error' => null]);

        if (str_ends_with((string) $this->run->file_path, '.zip')) {
            resolve(Archive::class)->unpack($this->run, $this->run->file_path);
        }

        resolve(RunAnalyser::class)->analyse($this->run, $this->sheet);

        resolve(SheetPictures::class)->collect($this->run, $this->run->definition['source']['sheet']);

        if ($this->run->analysis['source'] === 'saved') {
            $this->run->update(['state' => RunState::Checking]);

            $this->next(new CheckRun($this->run));

            return;
        }

        $this->run->update(['state' => RunState::NeedsReview]);
    }

    /**
     * @return list<RunState>
     */
    protected function states(): array
    {
        return [RunState::Uploaded, RunState::Analysing];
    }
}
