<?php

namespace Webkul\Admin\DataGrids\Settings\DataTransfer;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\Admin\Traits\GatesJobTypes;
use Webkul\Admin\Traits\SearchesJobTypeTitles;
use Webkul\DataGrid\DataGrid;

class ExportDataGrid extends DataGrid
{
    use GatesJobTypes, SearchesJobTypeTitles;

    /**
     * The registries whose job types the grid lists.
     *
     * @return list<string>
     */
    protected function jobTypeRegistries(): array
    {
        return ['exporters'];
    }

    /**
     * Prepare query builder.
     *
     * @return Builder
     */
    public function prepareQueryBuilder()
    {
        $queryBuilder = DB::table('job_instances')
            ->addSelect(
                'id',
                'code',
                'entity_type',
                'action',

            )->where('type', 'export')
            ->whereNotIn('entity_type', $this->hiddenJobTypes('exporters'));

        return $queryBuilder;
    }

    /**
     * Add columns.
     *
     * @return void
     */
    public function prepareColumns()
    {
        $this->addColumn([
            'index'      => 'id',
            'label'      => trans('admin::app.settings.data-transfer.imports.index.datagrid.id'),
            'type'       => 'integer',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'code',
            'label'      => trans('admin::app.settings.data-transfer.imports.index.datagrid.code'),
            'type'       => 'text',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'entity_type',
            'label'      => trans('admin::app.settings.data-transfer.imports.index.datagrid.type'),
            'type'       => 'text',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
            'closure'    => fn ($row) => $this->jobTypeTitle($row->entity_type),
        ]);
    }

    /**
     * Prepare actions.
     *
     * @return void
     */
    public function prepareActions()
    {
        if (bouncer()->hasPermission('data_transfer.export.execute')) {
            $this->addAction([
                'index'  => 'export',
                'icon'   => 'icon-export',
                'title'  => trans('admin::app.settings.data-transfer.exports.index.datagrid.export'),
                'method' => 'GET',
                'url'    => function ($row) {
                    return route('admin.settings.data_transfer.exports.export-view', $row->id);
                },
            ]);
        }

        if (bouncer()->hasPermission('data_transfer.export.edit')) {
            $this->addAction([
                'index'  => 'edit',
                'icon'   => 'icon-edit',
                'title'  => trans('admin::app.settings.data-transfer.exports.index.datagrid.edit'),
                'method' => 'GET',
                'url'    => function ($row) {
                    return route('admin.settings.data_transfer.exports.edit', $row->id);
                },
            ]);
        }

        if (bouncer()->hasPermission('data_transfer.export.delete')) {
            $this->addAction([
                'index'  => 'delete',
                'icon'   => 'icon-delete',
                'title'  => trans('admin::app.settings.data-transfer.exports.index.datagrid.delete'),
                'method' => 'DELETE',
                'url'    => function ($row) {
                    return route('admin.settings.data_transfer.exports.delete', $row->id);
                },
            ]);
        }
    }
}
