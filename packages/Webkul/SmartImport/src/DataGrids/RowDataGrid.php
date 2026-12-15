<?php

namespace Webkul\SmartImport\DataGrids;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Repositories\SmartImportRowRepository;
use Webkul\SmartImport\Services\RunPresenter;

class RowDataGrid extends DataGrid
{
    protected $sortColumn = 'number';

    protected $sortOrder = 'asc';

    protected $itemsPerPage = 20;

    protected SmartImportRun $run;

    /**
     * Rows of the page being shown, by id.
     *
     * @var Collection<int, SmartImportRow>
     */
    protected Collection $rows;

    /**
     * Parents of the rows being shown, by SKU.
     *
     * @var Collection<string, SmartImportRow>
     */
    protected Collection $parents;

    /**
     * @var array<string, string>|null
     */
    protected ?array $labels = null;

    /**
     * Labels of the options the rows on the page choose.
     *
     * @var array<string, array<string, string>>
     */
    protected array $optionLabels = [];

    /**
     * Present the staged rows and their review outcomes for a run.
     */
    public function __construct(
        protected RunPresenter $presenter,
        protected SmartImportRowRepository $rowRepository,
    ) {}

    /**
     * List the rows of this run.
     */
    public function setRun(SmartImportRun $run): self
    {
        $this->run = $run;

        return $this;
    }

    /**
     * Prepare query builder.
     */
    public function prepareQueryBuilder(): Builder
    {
        return DB::table('smart_import_rows')
            ->select('id', 'number', 'generated', 'sku', 'parent_sku', 'is_update', 'status')
            ->where('run_id', $this->run->id);
    }

    /**
     * Sort as asked, then by id so pages never repeat a row.
     */
    public function processRequestedSorting(array $requestedSort): Builder
    {
        return parent::processRequestedSorting($requestedSort)->orderBy('id');
    }

    /**
     * Paginate as asked.
     */
    public function processRequestedPagination(array $requestedPagination): LengthAwarePaginator
    {
        $page = parent::processRequestedPagination($requestedPagination);

        $this->rows = $this->run->rows()->whereKey($page->pluck('id'))->get()->keyBy('id');
        $this->parents = $this->rowRepository->firstBySku($this->run->id, $this->rows->pluck('parent_sku'));
        $this->optionLabels = $this->presenter->optionLabels($this->run, $this->rows->concat($this->parents));

        return $page;
    }

    /**
     * Add columns.
     */
    public function prepareColumns(): void
    {
        $this->addColumn([
            'index'      => 'number',
            'label'      => trans('smart-import::app.report.row'),
            'type'       => 'integer',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => true,
            'closure'    => fn (object $row): string => $row->generated ? '–' : (string) $row->number,
        ]);

        $this->addColumn([
            'index'      => 'sku',
            'label'      => trans('smart-import::app.targets.sku'),
            'type'       => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
        ]);

        if ($this->run->rows()->whereNotNull('parent_sku')->exists()) {
            $this->addColumn([
                'index'      => 'parent_sku',
                'label'      => trans('smart-import::app.targets.parent'),
                'type'       => 'string',
                'searchable' => true,
                'filterable' => true,
                'sortable'   => true,
            ]);
        }

        foreach ($this->presenter->previewFields($this->run) as $code => $label) {
            $this->addColumn([
                'index'      => "preview_{$code}",
                'label'      => $label,
                'type'       => 'string',
                'searchable' => false,
                'filterable' => false,
                'sortable'   => false,
                'closure'    => fn (object $row): string => $this->value($row->id, (string) $code),
            ]);
        }

        $this->addColumn([
            'index'      => 'is_update',
            'label'      => trans('smart-import::app.review.action'),
            'type'       => 'boolean',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => true,
            'closure'    => fn (object $row): string => e(trans('smart-import::app.review.'.($row->is_update ? 'update' : 'new'))),
        ]);

        $this->addColumn([
            'index'      => 'status',
            'label'      => trans('smart-import::app.grid.state'),
            'type'       => 'dropdown',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
            'options'    => [
                'type'   => 'basic',
                'params' => [
                    'options' => array_map(fn (RowStatus $status): array => [
                        'label' => $status->label(),
                        'value' => $status->value,
                    ], RowStatus::cases()),
                ],
            ],
            'closure'    => fn (object $row): string => $this->statusLabel($row->status),
        ]);

        $this->addColumn([
            'index'      => 'reasons',
            'label'      => trans('smart-import::app.report.reasons'),
            'type'       => 'string',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => false,
            'closure'    => fn (object $row): string => $this->reasons($row->id),
        ]);
    }

    protected function value(int $id, string $code): string
    {
        $row = $this->rows->get($id);

        return $row ? e($this->presenter->values($this->run, $row, $this->parents->get($row->parent_sku), $this->optionLabels)[$code] ?? '') : '';
    }

    protected function statusLabel(string $status): string
    {
        $status = RowStatus::tryFrom($status);

        return $status ? '<p class="'.$status->labelClass().'">'.e($status->label()).'</p>' : '';
    }

    /**
     * Reasons of a row on two lines at most, the same reason said once with all its values; the full text is the tooltip.
     */
    protected function reasons(int $id): string
    {
        $labels = $this->labels ??= $this->presenter->labels($this->run);
        $merged = [];

        foreach ($this->rows->get($id)->problems ?? [] as $problem) {
            $key = $problem['code']."\n".($problem['column'] ?? '')."\n".($problem['scope'] ?? '');

            if (isset($merged[$key]['value'], $problem['value'])) {
                $merged[$key]['value'] .= ', '.$problem['value'];

                continue;
            }

            $merged[$key] ??= $problem;
        }

        $reasons = array_map(fn (array $problem): string => $this->presenter->describe($problem, $labels), array_values($merged));

        return '<span class="block whitespace-normal break-words line-clamp-2" title="'.e(implode("\n", $reasons)).'">'.e(implode(' ', $reasons)).'</span>';
    }
}
