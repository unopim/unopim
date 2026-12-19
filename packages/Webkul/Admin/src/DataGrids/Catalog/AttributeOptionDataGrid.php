<?php

namespace Webkul\Admin\DataGrids\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Helpers\Database\GrammarQueryManager;
use Webkul\DataGrid\DataGrid;

class AttributeOptionDataGrid extends DataGrid
{
    protected ?int $attributeId;

    /**
     * Get the attribute ID.
     */
    public function getAttributeId(): int
    {
        return $this->attributeId;
    }

    /**
     * Set the attribute ID.
     */
    public function setAttributeId(int $attributeId): self
    {
        $this->attributeId = $attributeId;

        return $this;
    }

    /**
     * Prepare query builder.
     *
     * @return Builder
     */
    public function prepareQueryBuilder()
    {
        $queryGrammar = DB::getQueryGrammar();

        $this->attributeId ??= request()->id;

        $queryBuilder = DB::table('attribute_options')
            ->leftJoin('attribute_option_translations as attribute_option_label', function ($join) {
                $join->on('attribute_option_label.attribute_option_id', '=', 'attribute_options.id');
            })
            ->where('attribute_options.attribute_id', $this->attributeId)
            ->select(
                'attribute_options.id',
                'attribute_options.code',
                'attribute_options.swatch_value',
            )
            ->groupBy('attribute_options.id')
            ->orderBy('attribute_options.sort_order', 'asc');

        $locales = core()->getAllActiveLocales()->pluck('code');

        foreach ($locales as $locale) {
            $labelColumn = $queryGrammar->wrap('attribute_option_label.label');
            $localeColumn = $queryGrammar->wrap('attribute_option_label.locale');
            $labelAliasColumn = $queryGrammar->wrap('name_'.$locale);

            $queryBuilder->addSelect(DB::raw(
                "MAX(CASE WHEN {$localeColumn} = '{$locale}' THEN {$labelColumn} END) as {$labelAliasColumn}"
            ));
        }

        $grammar = GrammarQueryManager::getGrammar();

        $this->addFilter('id', 'attribute_options.id');

        $optionCodeColumn = $queryGrammar->wrap('attribute_options.code');
        $optionIdColumn = $queryGrammar->wrap('attribute_options.id');
        $translationsTable = $queryGrammar->wrapTable('attribute_option_translations');

        $concatExpr = $grammar->concat($optionCodeColumn, "' '", 'label');
        $this->addFilter('code', DB::raw("(SELECT {$grammar->groupConcat($concatExpr, separator: ' ')} FROM {$translationsTable} WHERE attribute_option_id = {$optionIdColumn})"));

        return $queryBuilder;
    }

    /**
     * Add columns.
     *
     * @return void
     */
    public function prepareColumns()
    {
        $locales = core()->getAllActiveLocales()->pluck('code');

        $currentLocaleCode = core()->getCurrentLocale()?->code;

        $this->addColumn([
            'index'      => 'code',
            'label'      => trans('admin::app.catalog.attributes.index.datagrid.code'),
            'type'       => 'string',
            'searchable' => true,
            'filterable' => false,
            'sortable'   => false,
        ]);

        foreach ($locales as $locale) {
            $this->addColumn([
                'index'      => 'name_'.$locale,
                'label'      => \Locale::getDisplayName($locale, $currentLocaleCode),
                'type'       => 'string',
                'searchable' => false,
                'filterable' => false,
                'sortable'   => false,
            ]);
        }
    }

    /**
     * Prepare actions.
     *
     * @return void
     */
    public function prepareActions()
    {
        if (bouncer()->hasPermission('catalog.attributes.edit')) {
            $this->addAction([
                'icon'   => 'icon-edit',
                'index'  => 'edit',
                'title'  => trans('admin::app.catalog.attributes.index.datagrid.edit'),
                'method' => 'GET',
                'url'    => function ($row) {
                    return route('admin.catalog.attributes.options.update', ['attribute_id' => $this->attributeId, 'id' => $row->id]);
                },
            ]);
        }

        if (bouncer()->hasPermission('catalog.attributes.delete')) {
            $this->addAction([
                'icon'   => 'icon-delete',
                'index'  => 'delete',
                'title'  => trans('admin::app.catalog.attributes.index.datagrid.delete'),
                'method' => 'DELETE',
                'url'    => function ($row) {
                    return route('admin.catalog.attributes.options.delete', ['attribute_id' => $this->attributeId, 'id' => $row->id]);
                },
            ]);
        }
    }
}
