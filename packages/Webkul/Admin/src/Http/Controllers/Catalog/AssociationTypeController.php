<?php

namespace Webkul\Admin\Http\Controllers\Catalog;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\LazyCollection;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Catalog\AssociationTypeDataGrid;
use Webkul\Admin\Helpers\MassActionCounter;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\AssociationTypeMassUpdateRequest;
use Webkul\Admin\Http\Requests\AssociationTypeRequest;
use Webkul\Admin\Http\Requests\SelectableMassDestroyRequest;
use Webkul\Admin\Http\Resources\Catalog\AssociationTypeLinkResource;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Product\Repositories\AssociationTypeRepository;

class AssociationTypeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected AssociationTypeRepository $associationTypeRepository,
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
            return app(AssociationTypeDataGrid::class)->toJson();
        }

        return view('admin::catalog.associations.types.index');
    }

    /**
     * Paginated, locale-aware lookup of active association types with their full
     * field graph. The product-edit Links switcher ships name-only types and
     * calls this with `codes` to hydrate a tab's fields the first time it is
     * opened, so the edit payload stays flat as configured types grow.
     */
    public function search(): JsonResponse
    {
        if (! bouncer()->hasPermission('catalog.products')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $query = $this->associationTypeRepository->getModel()->newQuery()
            ->where('status', 1)
            ->with(['translations', 'fields.translations', 'fields.options.translations']);

        $codes = array_filter((array) request('codes', []), 'is_string');

        if ($codes !== []) {
            $query->whereIn('code', $codes);
        }

        $search = trim((string) request('query', ''));

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->whereHas(
                    'translations',
                    fn ($translation) => $translation->whereLike('name', '%'.$search.'%', false)
                )->orWhereLike('code', '%'.$search.'%', false);
            });
        }

        $page = max(1, (int) request('page', 1));

        $paginator = $query->orderBy('position')->paginate(20, ['*'], 'page', $page);

        return AssociationTypeLinkResource::collection($paginator)->response();
    }

    /**
     * Store a newly created resource in storage.
     *
     * The create modal collects only a code, so the redirect hands the user to
     * the edit page to configure labels and per-link fields. Only the seeder may
     * mark a type as a default, and the code stands in as the label until one is
     * set.
     */
    public function store(AssociationTypeRequest $associationTypeRequest): RedirectResponse|JsonResponse
    {
        $requestData = $associationTypeRequest->all();

        $requestData['is_user_defined'] = 1;
        $requestData['status'] = $requestData['status'] ?? 1;

        if (! isset($requestData['position']) || $requestData['position'] === '' || $requestData['position'] === null) {
            $requestData['position'] = ((int) $this->associationTypeRepository->max('position')) + 1;
        }

        $localeCode = core()->getRequestedLocaleCode();

        if (empty($requestData[$localeCode]['name'] ?? null)) {
            $requestData[$localeCode]['name'] = $requestData['code'];
        }

        Event::dispatch('catalog.association_type.create.before');

        $associationType = $this->associationTypeRepository->create($requestData);

        Event::dispatch('catalog.association_type.create.after', $associationType);

        session()->flash('success', trans('admin::app.catalog.association_types.create-success'));

        return redirect()->route('admin.catalog.association_types.edit', $associationType->id);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View
    {
        return view('admin::catalog.associations.types.edit', [
            'associationType' => $this->associationTypeRepository
                ->with(['translations', 'fields.translations', 'fields.options.translations'])
                ->findOrFail($id),
            'locales' => $this->localeRepository->getActiveLocales(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * `code` and `is_user_defined` are immutable once the type exists.
     */
    public function update(AssociationTypeRequest $associationTypeRequest, int $id): RedirectResponse|JsonResponse
    {
        $requestData = $associationTypeRequest->except(['code', 'is_user_defined']);

        Event::dispatch('catalog.association_type.update.before', $id);

        $associationType = $this->associationTypeRepository->update($requestData, $id);

        Event::dispatch('catalog.association_type.update.after', $associationType);

        session()->flash('success', trans('admin::app.catalog.association_types.update-success'));

        return redirect()->route('admin.catalog.association_types.edit', $id);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        return $this->deleteAssociationTypes(LazyCollection::make([$id]), single: true);
    }

    /**
     * Delete the selected user-defined association types.
     */
    public function massDestroy(SelectableMassDestroyRequest $massDestroyRequest): JsonResponse
    {
        return $this->deleteAssociationTypes($massDestroyRequest->selectedIds(AssociationTypeDataGrid::class));
    }

    /**
     * Lock the selected types before checking protection and dispatching delete events.
     */
    private function deleteAssociationTypes(LazyCollection $ids, bool $single = false): JsonResponse
    {
        $counter = new MassActionCounter;
        $found = false;

        try {
            foreach ($ids->chunk(1000) as $chunk) {
                DB::transaction(function () use ($chunk, $counter, &$found): void {
                    $selected = $chunk->unique()->all();
                    $userDefined = $this->associationTypeRepository->lockUserDefinedFlags($selected);

                    $found = $found || $userDefined !== [];

                    foreach ($selected as $id) {
                        if (empty($userDefined[$id])) {
                            $counter->skipped();

                            continue;
                        }

                        Event::dispatch('catalog.association_type.delete.before', $id);

                        $this->associationTypeRepository->delete($id);

                        Event::dispatch('catalog.association_type.delete.after', $id);

                        $counter->succeeded();
                    }
                });
            }
        } catch (\Exception $e) {
            report($e);

            return new JsonResponse([
                'message' => trans($single
                    ? 'admin::app.catalog.association_types.delete-failed'
                    : 'admin::app.components.datagrid.index.action-failed'),
            ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }

        if (! $found) {
            return new JsonResponse([
                'message' => trans('admin::app.catalog.association_types.record-not-found'),
            ], JsonResponse::HTTP_NOT_FOUND);
        }

        if ($single) {
            if ($counter->changedNothing()) {
                return new JsonResponse([
                    'message' => trans('admin::app.catalog.association_types.user-define-error'),
                ], JsonResponse::HTTP_BAD_REQUEST);
            }

            return $this->respondDeleted(trans('admin::app.catalog.association_types.delete-success'));
        }

        return $this->respondMassAction(
            $counter,
            'admin::app.catalog.association_types.index.datagrid.mass-delete-failed',
            'admin::app.catalog.association_types.index.datagrid.mass-delete-partial',
            'admin::app.catalog.association_types.index.datagrid.mass-delete-success',
            JsonResponse::HTTP_BAD_REQUEST,
        );
    }

    /**
     * Update the remaining association types and report any deleted selections.
     */
    public function massUpdate(AssociationTypeMassUpdateRequest $massUpdateRequest): JsonResponse
    {
        $ids = $massUpdateRequest->selectedIds(AssociationTypeDataGrid::class);
        $value = $massUpdateRequest->boolean('value');
        $counter = new MassActionCounter;

        try {
            foreach ($ids->chunk(1000) as $chunk) {
                DB::transaction(function () use ($chunk, $value, $counter): void {
                    $existing = $this->associationTypeRepository->lockUserDefinedFlags($chunk->all());

                    foreach ($chunk as $id) {
                        if (! isset($existing[$id])) {
                            $counter->skipped();

                            continue;
                        }

                        Event::dispatch('catalog.association_type.update.before', $id);

                        $this->associationTypeRepository->update(['status' => $value], $id);

                        Event::dispatch('catalog.association_type.update.after', $id);

                        $counter->succeeded();
                    }
                });
            }
        } catch (\Exception $e) {
            report($e);

            return new JsonResponse([
                'message' => trans('admin::app.components.datagrid.index.action-failed'),
            ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->respondMassAction(
            $counter,
            'admin::app.catalog.association_types.record-not-found',
            'admin::app.catalog.association_types.index.datagrid.mass-update-partial',
            'admin::app.catalog.association_types.index.datagrid.mass-update-success',
            JsonResponse::HTTP_NOT_FOUND,
        );
    }
}
