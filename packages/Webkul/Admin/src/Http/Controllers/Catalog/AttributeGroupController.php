<?php

namespace Webkul\Admin\Http\Controllers\Catalog;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Catalog\AttributeGroupDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Attribute\Repositories\AttributeGroupRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Core\Rules\Code;
use Webkul\Product\Repositories\ProductRepository;

class AttributeGroupController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeGroupRepository $attributeGroupRepository,
        protected ProductRepository $productRepository,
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
            return app(AttributeGroupDataGrid::class)->toJson();
        }

        return view('admin::catalog.attributegroups.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('admin::catalog.attributegroups.create', ['locales' => $this->localeRepository->getActiveLocales()]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(): RedirectResponse
    {
        $this->validate(request(), [
            'code'                                   => ['required', 'unique:attribute_groups,code', new Code],
            core()->getRequestedLocaleCode().'.name' => ['required', 'string', 'max:191'],
        ]);

        $requestData = request()->all();

        Event::dispatch('catalog.attribute.group.create.before');

        $attributeGroup = $this->attributeGroupRepository->create($requestData);

        Event::dispatch('catalog.attribute.group.create.after', $attributeGroup);

        session()->flash('success', trans('admin::app.catalog.attribute-groups.create-success'));

        return redirect()->route('admin.catalog.attribute.groups.index');
    }

    /**
     * Create an attribute group inline (from the family's assign-group modal) and return it as a
     * select option. Only the current locale's name is captured; other locales are filled later.
     */
    public function quickStore(): JsonResponse
    {
        $this->validate(request(), [
            'code' => ['required', 'unique:attribute_groups,code', new Code],
            'name' => ['required', 'string', 'max:191'],
        ]);

        $locale = core()->getRequestedLocaleCode();

        Event::dispatch('catalog.attribute.group.create.before');

        $attributeGroup = $this->attributeGroupRepository->create([
            'code'   => request()->input('code'),
            $locale  => ['name' => request()->input('name')],
        ]);

        Event::dispatch('catalog.attribute.group.create.after', $attributeGroup);

        $attributeGroup->refresh();

        $name = $attributeGroup->translate($locale)?->name;

        return new JsonResponse([
            'data' => [
                'id'    => $attributeGroup->id,
                'code'  => $attributeGroup->code,
                'label' => $name ?: '['.$attributeGroup->code.']',
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View|JsonResponse|RedirectResponse
    {
        $attributeGroup = $this->attributeGroupRepository->find($id);

        if (! $attributeGroup) {
            return $this->groupNotFound();
        }

        $locales = $this->localeRepository->getActiveLocales();

        return view('admin::catalog.attributegroups.edit', compact('attributeGroup', 'locales'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(int $id): JsonResponse|RedirectResponse
    {
        if (! $this->attributeGroupRepository->find($id)) {
            return $this->groupNotFound();
        }

        $this->validate(request(), [
            'code' => ['required', 'unique:attribute_groups,code,'.$id, new Code],
        ]);

        $requestData = request()->except(['code']);

        Event::dispatch('catalog.attribute.group.update.before', $id);

        $attributeGroup = $this->attributeGroupRepository->update($requestData, $id);

        Event::dispatch('catalog.attributegroup.update.after', $attributeGroup);

        session()->flash('success', trans('admin::app.catalog.attribute-groups.update-success'));

        return redirect()->route('admin.catalog.attribute.groups.edit', $id);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse|RedirectResponse
    {
        $attributeGroup = $this->attributeGroupRepository->find($id);

        if (! $attributeGroup) {
            return $this->groupNotFound();
        }

        if ($attributeGroup->groupMappings()->count()) {
            return new JsonResponse([
                'message' => trans('admin::app.catalog.attribute-groups.attribute-group-error'),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        try {
            Event::dispatch('catalog.attribute.group.delete.before', $id);

            $this->attributeGroupRepository->delete($id);

            Event::dispatch('catalog.attribute.group.delete.after', $id);

            return new JsonResponse([
                'message' => trans('admin::app.catalog.attribute-groups.delete-success'),
            ]);
        } catch (\Exception $e) {
            report($e);

            return new JsonResponse([
                'message' => trans('admin::app.catalog.attribute-groups.delete-failed'),
            ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Answer a request for a group that no longer exists, such as one deleted in another tab.
     */
    private function groupNotFound(): JsonResponse|RedirectResponse
    {
        return $this->respondError(
            trans('admin::app.catalog.attribute-groups.record-not-found'),
            JsonResponse::HTTP_NOT_FOUND,
            route('admin.catalog.attribute.groups.index')
        );
    }
}
