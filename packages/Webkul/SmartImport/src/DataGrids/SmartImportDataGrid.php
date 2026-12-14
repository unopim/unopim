<?php

namespace Webkul\SmartImport\DataGrids;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\SmartImport\Enums\RunState;

class SmartImportDataGrid extends DataGrid
{
    /**
     * Prepare query builder.
     */
    public function prepareQueryBuilder(): Builder
    {
        $admin = auth()->guard('admin')->user();

        return DB::table('smart_import_runs')
            ->select('id', 'file_name', 'state', 'created_at')
            ->when($admin->role?->permission_type !== 'all', fn (Builder $query): Builder => $query->where('admin_id', $admin->id));
    }

    /**
     * Add columns.
     */
    public function prepareColumns(): void
    {
        $this->addColumn([
            'index'      => 'id',
            'label'      => trans('smart-import::app.grid.id'),
            'type'       => 'integer',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'file_name',
            'label'      => trans('smart-import::app.grid.file'),
            'type'       => 'text',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'state',
            'label'      => trans('smart-import::app.grid.state'),
            'type'       => 'text',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => true,
            'closure'    => fn (object $row): string => $this->stateLabel($row->state),
        ]);

        $this->addColumn([
            'index'      => 'created_at',
            'label'      => trans('smart-import::app.grid.uploaded'),
            'type'       => 'datetime',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
        ]);
    }

    protected function stateLabel(string $state): string
    {
        $state = RunState::tryFrom($state);

        return $state ? '<p class="'.$state->labelClass().'">'.e($state->label()).'</p>' : '';
    }

    /**
     * Prepare actions.
     */
    public function prepareActions(): void
    {
        $this->addAction([
            'index'  => 'edit',
            'icon'   => 'icon-edit',
            'title'  => trans('smart-import::app.grid.open'),
            'method' => 'GET',
            'url'    => fn (object $row): string => route('admin.smart_imports.show', $row->id),
        ]);

        if (bouncer()->hasPermission('data_transfer.smart_imports.delete')) {
            $this->addAction([
                'index'  => 'delete',
                'icon'   => 'icon-delete',
                'title'  => trans('smart-import::app.grid.delete'),
                'method' => 'DELETE',
                'url'    => fn (object $row): string => route('admin.smart_imports.delete', $row->id),
            ]);
        }
    }
}
