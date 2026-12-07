<?php

namespace Webkul\Admin\Http\Controllers\Catalog;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Catalog\CategoryFieldDataGrid;
use Webkul\Admin\Helpers\MassActionCounter;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\CategoryFieldForm;
use Webkul\Admin\Http\Requests\SelectableMassDestroyRequest;
use Webkul\Admin\Http\Requests\SelectableMassUpdateRequest;
use Webkul\Category\Repositories\CategoryFieldRepository;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Repositories\LocaleRepository;

class CategoryFieldController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected CategoryFieldRepository $categoryFieldRepository,
        protected CategoryRepository $categoryRepository,
        protected LocaleRepository $localeRepository
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return View
     */
    public function index(): View|JsonResponse
    {
        if (request()->ajax()) {
            return app(CategoryFieldDataGrid::class)->toJson();
        }

        return view('admin::catalog.categories.field.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('admin::catalog.categories.field.create', ['locales' => $this->localeRepository->getActiveLocales()]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CategoryFieldForm $request): RedirectResponse|JsonResponse
    {
        $requestData = array_merge([
            'status'   => 1,
            'position' => 0,
            'section'  => 'left',
        ], request()->all());

        if (($requestData['validation'] ?? null) === 'none') {
            $requestData['validation'] = null;
        }

        Event::dispatch('catalog.category_field.create.before');

        $attribute = $this->categoryFieldRepository->create($requestData);

        Event::dispatch('catalog.category_field.create.after', $attribute);

        session()->flash('success', trans('admin::app.catalog.category_fields.create-success'));

        return redirect()->route('admin.catalog.category_fields.edit', $attribute->id);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View|JsonResponse|RedirectResponse
    {
        $categoryField = $this->categoryFieldRepository->find($id);

        if (! $categoryField) {
            return $this->categoryFieldNotFound();
        }

        return view('admin::catalog.categories.field.edit', [
            'categoryField' => $categoryField,
            'locales'       => $this->localeRepository->getActiveLocales(),
        ]);
    }

    /**
     * Get attribute options associated with attribute.
     */
    public function getCategoryFieldOptions(int $id): Collection|JsonResponse|RedirectResponse
    {
        $categoryField = $this->categoryFieldRepository->find($id);

        if (! $categoryField) {
            return $this->categoryFieldNotFound();
        }

        return $categoryField->options()->orderBy('sort_order')->get();
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(CategoryFieldForm $request, int $id): JsonResponse|RedirectResponse
    {
        if (! $this->categoryFieldRepository->find($id)) {
            return $this->categoryFieldNotFound();
        }

        $requestData = request()->except(['code', 'type', '_options_dirty']);

        Event::dispatch('catalog.category_field.update.before', $id);

        $categoryField = $this->categoryFieldRepository->update($requestData, $id);

        Event::dispatch('catalog.category_field.update.after', $categoryField);

        session()->flash('success', trans('admin::app.catalog.category_fields.update-success'));

        return to_route('admin.catalog.category_fields.edit', $id);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse|RedirectResponse
    {
        $category = $this->categoryFieldRepository->find($id);

        if (! $category) {
            return $this->categoryFieldNotFound();
        }

        if (! $category->canBeDeleted()) {
            return new JsonResponse([
                'message' => trans('admin::app.catalog.category_fields.index.datagrid.delete-failed'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        try {
            Event::dispatch('catalog.category_field.delete.before', $id);

            $this->categoryFieldRepository->delete($id);

            Event::dispatch('catalog.category_field.delete.after', $id);

            return new JsonResponse([
                'message' => trans('admin::app.catalog.category_fields.delete-success'),
            ]);
        } catch (\Exception $e) {
            report($e);
        }

        return new JsonResponse([
            'message' => trans('admin::app.catalog.category_fields.delete-failed'),
        ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Remove the specified resources from database. Protected fields and fields already deleted
     * elsewhere are skipped and counted; when nothing was deleted it answers 404, unless every
     * selected field still exists and is protected.
     */
    public function massDestroy(SelectableMassDestroyRequest $massDestroyRequest): JsonResponse|RedirectResponse
    {
        $indices = $massDestroyRequest->selectedIds(CategoryFieldDataGrid::class);
        $counter = new MassActionCounter;
        $missing = false;

        foreach ($indices as $index) {
            $category = $this->categoryFieldRepository->find($index);

            if (! $category) {
                $missing = true;
                $counter->skipped();

                continue;
            }

            if (! $category->canBeDeleted()) {
                $counter->skipped();

                continue;
            }

            Event::dispatch('catalog.category_field.delete.before', $index);

            $this->categoryFieldRepository->delete($index);
            $counter->succeeded();

            Event::dispatch('catalog.category_field.delete.after', $index);
        }

        if ($counter->succeededCount() === 0 && ($missing || $counter->skippedCount() === 0)) {
            return $this->categoryFieldNotFound();
        }

        return $this->respondMassAction(
            $counter,
            'admin::app.catalog.category_fields.index.datagrid.mass-delete-failed',
            'admin::app.catalog.category_fields.index.datagrid.mass-delete-partial',
            'admin::app.catalog.category_fields.index.datagrid.mass-delete-success',
            JsonResponse::HTTP_BAD_REQUEST,
        );
    }

    /**
     * Updates the status of category fields. Fields already deleted elsewhere are skipped
     * and counted; when none of the selected fields still exists, it answers 404.
     */
    public function massUpdate(SelectableMassUpdateRequest $massUpdateRequest): JsonResponse|RedirectResponse
    {
        $categoryFieldIds = $massUpdateRequest->selectedIds(CategoryFieldDataGrid::class);

        $value = $massUpdateRequest->input('value');

        $counter = new MassActionCounter;

        foreach ($categoryFieldIds as $fieldId) {
            if (! $this->categoryFieldRepository->find($fieldId)) {
                $counter->skipped();

                continue;
            }

            try {
                Event::dispatch('catalog.category_field.update.before', $fieldId);

                $this->categoryFieldRepository->update([
                    'status' => $value,
                ], $fieldId);

                $counter->succeeded();

                Event::dispatch('catalog.category_field.update.after', $fieldId);
            } catch (\Exception $e) {
                report($e);

                return new JsonResponse([
                    'message' => trans('admin::app.catalog.category_fields.index.datagrid.mass-update-failed'),
                ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
            }
        }

        if ($counter->succeededCount() === 0) {
            return $this->categoryFieldNotFound();
        }

        return $this->respondMassAction(
            $counter,
            'admin::app.catalog.category_fields.index.datagrid.mass-update-failed',
            'admin::app.catalog.category_fields.index.datagrid.mass-update-partial',
            'admin::app.catalog.category_fields.index.datagrid.mass-update-success',
        );
    }

    /**
     * Answer a request for a category field that no longer exists (deleted in another tab or by
     * another admin): a 404 with a message for JSON callers, otherwise a redirect to the listing
     * with an error flash.
     */
    private function categoryFieldNotFound(): JsonResponse|RedirectResponse
    {
        return $this->respondError(
            trans('admin::app.catalog.category_fields.record-not-found'),
            JsonResponse::HTTP_NOT_FOUND,
            route('admin.catalog.category_fields.index')
        );
    }
}
