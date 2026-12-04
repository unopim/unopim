<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Webkul\Admin\Http\Controllers\VueJsSelect\SelectOptionsController;
use Webkul\Admin\Http\Requests\SelectOptionsForm;

class ManageColumnController extends SelectOptionsController
{
    /**
     * Get a list of available default values for columns
     */
    public function getDefaultColumns(string $source = 'product', ?string $query = ''): array
    {
        switch ($source) {
            case 'product':
                $columns = collect([
                    'type'             => 'admin::app.catalog.products.index.datagrid.type',
                    'variant_count'    => 'admin::app.catalog.products.index.datagrid.variants',
                    'status'           => 'admin::app.catalog.products.index.datagrid.status',
                    'attribute_family' => 'admin::app.catalog.products.index.datagrid.attribute-family',
                    'parent'           => 'admin::app.catalog.products.index.datagrid.parent',
                    'product_id'       => 'admin::app.catalog.products.index.datagrid.id',
                    'created_at'       => 'admin::app.catalog.products.index.datagrid.created-at',
                    'updated_at'       => 'admin::app.catalog.products.index.datagrid.updated-at',
                    'completeness'     => 'completeness::app.components.layouts.sidebar.completeness',
                ])->map(fn (string $key, string $code): array => ['code' => $code, 'label' => trans($key)])->values()->all();

                if ($query) {
                    $query = strtolower($query);

                    $columns = array_values(array_filter(
                        $columns,
                        fn ($col) => str_contains(strtolower($col['label']), $query)
                    ));
                }

                return $columns;
            default:
                return [];
        }
    }

    /**
     * get available columns
     */
    public function availableColumns(SelectOptionsForm $request): JsonResponse
    {
        $entityName = $request->validated('entityName');
        $source = $request->validated('source') ?? 'product';
        $page = $request->validated('page') ?? 1;
        $limit = (int) ($request->validated('limit') ?? self::DEFAULT_PER_PAGE);
        $query = (string) ($request->validated('query') ?? '');
        $queryParams = $request->except(['page', 'query', 'entityName']);

        $options = $this->getOptionsByParams($entityName, $page, $query, $queryParams, $limit);
        $currentLocaleCode = core()->getRequestedLocaleCode();
        $formattedOptions = $page == 1 ? $this->getDefaultColumns($source, $query) : [];

        foreach ($options as $option) {
            $formattedOptions[] = $this->formatOption($option, $currentLocaleCode, $entityName ?? '');
        }

        return new JsonResponse([
            'options'  => $formattedOptions,
            'page'     => $options->currentPage(),
            'lastPage' => $options->lastPage(),
        ]);

    }

    /**
     * {@inheritdoc}
     */
    protected function formatOption(Model $option, string $currentLocaleCode, string $entityName = '')
    {
        $translatedOptionLabel = $this->getTranslatedLabel($currentLocaleCode, $option, $entityName);

        return [
            'code'  => $option->code,
            'label' => ! empty($translatedOptionLabel) ? $translatedOptionLabel : "[{$option->code}]",
        ];
    }
}
