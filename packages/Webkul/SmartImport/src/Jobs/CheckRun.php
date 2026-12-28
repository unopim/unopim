<?php

namespace Webkul\SmartImport\Jobs;

use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\CatalogCreator;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\RunFailureException;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Repositories\SmartImportRunRepository;
use Webkul\SmartImport\Services\OptionCreator;
use Webkul\SmartImport\Services\RecipeKeeper;
use Webkul\SmartImport\Services\RunChecker;

/**
 * Checks the rows of a run in slices; once options the file needs were added, it checks once more.
 * Categories, families and other records the user chose to add are made first, from the problems of the last check,
 * since gathering them reads every row and is too slow for a web request.
 */
class CheckRun extends RunJob
{
    /**
     * Resume a check slice with its pending catalog writes and repeat-pass state.
     *
     * @param  array{0: string, 1: int, 2?: int}|null  $from
     * @param  list<class-string<CatalogCreator>>  $creators
     */
    public function __construct(
        SmartImportRun $run,
        public ?array $from = null,
        public bool $isRepeat = false,
        public array $creators = []
    ) {
        parent::__construct($run);
    }

    protected function work(): void
    {
        if ($this->from === null && $this->creators !== []) {
            if (! $this->canCreateMissing()) {
                $this->failed(new RunFailureException('admin::app.common.unauthorized'));

                return;
            }

            $this->createMissing();
        }

        $checker = resolve(RunChecker::class);
        $from = $checker->checkSlice($this->run, $this->from, self::SLICE_SECONDS);

        if ($from !== null) {
            $this->run->touch();

            $this->next(new self($this->run, $from, $this->isRepeat));

            return;
        }

        if (! $this->isRepeat && resolve(OptionCreator::class)->createMissing($this->run)) {
            resolve(Catalog::class)->forget();

            $this->next(new self($this->run, null, true));

            return;
        }

        $this->run->update(['state' => RunState::Ready, 'totals' => $checker->totals($this->run), 'error' => null]);

        if ($this->run->importsItself() && ($this->run->totals['ready'] ?? 0) > 0) {
            if (! resolve(SmartImportRunRepository::class)->move($this->run->id, [RunState::Ready], RunState::Importing)) {
                return;
            }

            $this->run->refresh();

            resolve(RecipeKeeper::class)->keep($this->run);

            $this->next(new PublishRun($this->run));
        }
    }

    /**
     * Check every requested write before any creator starts.
     */
    protected function canCreateMissing(): bool
    {
        return bouncer()->hasPermission(CatalogCreator::PERMISSION)
            && array_all($this->creators, fn (string $creator): bool => is_a($creator, CatalogCreator::class, true)
                && bouncer()->hasPermission($creator::PERMISSION));
    }

    protected function createMissing(): void
    {
        foreach ($this->creators as $creator) {
            $creator = resolve($creator);

            if ($creator instanceof CatalogCreator) {
                $creator->create($this->run);
            }
        }

        resolve(Catalog::class)->forget();
    }

    /**
     * @return list<RunState>
     */
    protected function states(): array
    {
        return [RunState::Checking];
    }
}
