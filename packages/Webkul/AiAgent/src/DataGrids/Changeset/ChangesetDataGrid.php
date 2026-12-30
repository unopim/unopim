<?php

namespace Webkul\AiAgent\DataGrids\Changeset;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\AiAgent\Models\Changeset;
use Webkul\DataGrid\DataGrid;

class ChangesetDataGrid extends DataGrid
{
    /**
     * Sort the newest change first.
     *
     * @var string
     */
    protected $sortOrder = 'desc';

    /**
     * Prepare query builder.
     */
    public function prepareQueryBuilder(): Builder
    {
        $queryBuilder = DB::table('ai_agent_changesets as changesets')
            ->leftJoin('admins', 'admins.id', '=', 'changesets.user_id')
            ->select(
                'changesets.id',
                'changesets.description',
                'changesets.source',
                'changesets.affected_count',
                'changesets.status',
                'changesets.status as current_status',
                'changesets.created_at',
                'admins.name as user_name',
            );

        $this->addFilter('id', 'changesets.id');
        $this->addFilter('description', 'changesets.description');
        $this->addFilter('source', 'changesets.source');
        $this->addFilter('status', 'changesets.status');
        $this->addFilter('created_at', 'changesets.created_at');
        $this->addFilter('user_name', 'admins.name');

        return $queryBuilder;
    }

    /**
     * Prepare columns.
     */
    public function prepareColumns(): void
    {
        $this->addColumn([
            'index'      => 'id',
            'label'      => trans('ai-agent::app.changesets.datagrid.id'),
            'type'       => 'integer',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'      => 'description',
            'label'      => trans('ai-agent::app.changesets.datagrid.description'),
            'type'       => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => false,
        ]);

        $this->addColumn([
            'index'              => 'source',
            'label'              => trans('ai-agent::app.changesets.datagrid.source'),
            'type'               => 'dropdown',
            'searchable'         => false,
            'filterable'         => true,
            'options'            => [
                'type' => 'basic',

                'params' => [
                    'options' => [
                        ['label' => trans('ai-agent::app.changesets.sources.chat'), 'value' => Changeset::SOURCE_CHAT],
                        ['label' => trans('ai-agent::app.changesets.sources.auto_enrichment'), 'value' => Changeset::SOURCE_AUTO_ENRICHMENT],
                    ],
                ],
            ],
            'sortable' => true,
            'closure'  => fn (object $row): string => e(trans('ai-agent::app.changesets.sources.'.($row->source ?: Changeset::SOURCE_CHAT))),
        ]);

        $this->addColumn([
            'index'      => 'user_name',
            'label'      => trans('ai-agent::app.changesets.datagrid.user'),
            'type'       => 'string',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
            'closure'    => fn (object $row): string => e($row->user_name ?? trans('ai-agent::app.changesets.system')),
        ]);

        $this->addColumn([
            'index'      => 'affected_count',
            'label'      => trans('ai-agent::app.changesets.datagrid.products'),
            'type'       => 'integer',
            'searchable' => false,
            'filterable' => false,
            'sortable'   => true,
        ]);

        $this->addColumn([
            'index'              => 'status',
            'label'              => trans('ai-agent::app.changesets.datagrid.status'),
            'type'               => 'dropdown',
            'searchable'         => false,
            'filterable'         => true,
            'options'            => [
                'type' => 'basic',

                'params' => [
                    'options' => [
                        ['label' => trans('ai-agent::app.changesets.statuses.applied'), 'value' => Changeset::STATUS_APPLIED],
                        ['label' => trans('ai-agent::app.changesets.statuses.rolled_back'), 'value' => Changeset::STATUS_ROLLED_BACK],
                    ],
                ],
            ],
            'sortable' => true,
            'closure'  => fn (object $row): string => $row->status === Changeset::STATUS_APPLIED
                ? '<span class="label-active">'.e(trans('ai-agent::app.changesets.statuses.applied')).'</span>'
                : '<span class="label-info">'.e(trans('ai-agent::app.changesets.statuses.rolled_back')).'</span>',
        ]);

        $this->addColumn([
            'index'      => 'created_at',
            'label'      => trans('ai-agent::app.changesets.datagrid.date'),
            'type'       => 'datetime',
            'searchable' => false,
            'filterable' => true,
            'sortable'   => true,
        ]);
    }

    /**
     * Prepare actions.
     */
    public function prepareActions(): void
    {
        if (! bouncer()->hasPermission('catalog.products.edit')) {
            return;
        }

        $this->addAction([
            'index'     => 'undo',
            'icon'      => 'icon-undo',
            'title'     => trans('ai-agent::app.changesets.datagrid.undo'),
            'method'    => 'POST',
            'url'       => fn (object $row): string => route('ai-agent.dashboard.rollback', $row->id),
            'condition' => fn (object $row): bool => $row->current_status === Changeset::STATUS_APPLIED,
        ]);
    }
}
