<?php

namespace Webkul\Measurement\Http\Controllers;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Measurement\DataGrids\MeasurementFamilyDataGrid;
use Webkul\Measurement\Http\Requests\MassDeleteMeasurementFamilyRequest;
use Webkul\Measurement\Repositories\AttributeMeasurementRepository;
use Webkul\Measurement\Repositories\MeasurementFamilyRepository;
use Webkul\Measurement\Validation\MeasurementFamilyValidator;

class MeasurementFamilyController extends Controller
{
    public function __construct(
        protected MeasurementFamilyRepository $measurementFamilyRepository,
        protected LocaleRepository $localeRepository,
        protected AttributeMeasurementRepository $attributeMeasurementRepository
    ) {}

    /**
     * Display a listing of measurement families.
     *
     * @return View|JsonResponse
     */
    public function index()
    {
        if (request()->ajax()) {
            return resolve(MeasurementFamilyDataGrid::class)->toJson();
        }
        $locales = $this->localeRepository->getActiveLocales();

        return view('measurement::measurement-families.index', ['locales' => $locales]);

    }

    /**
     * Store a newly created measurement family.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate(MeasurementFamilyValidator::storeRules(), MeasurementFamilyValidator::messages());

        if ($this->measurementFamilyRepository->count() >= MeasurementFamilyValidator::MAX_FAMILIES) {
            return response()->json([
                'success' => false,
                'message' => trans('measurement::app.messages.family.limit_reached', [
                    'max' => MeasurementFamilyValidator::MAX_FAMILIES,
                ]),
            ], 422);
        }

        try {
            $units = [
                [
                    'code'                  => $request->standard_unit_code,
                    'labels'                => [],
                    'symbol'                => $request->symbol,
                    'convert_from_standard' => [
                        [
                            'value'    => '1',
                            'operator' => 'mul',
                        ],
                    ],
                ],
            ];

            $data = [
                'code'          => $request->code,
                'name'          => $request->code,
                'labels'        => [],
                'standard_unit' => $request->standard_unit_code,
                'units'         => $units,
                'symbol'        => $request->symbol,
            ];

            $family = $this->measurementFamilyRepository->create($data);

            session()->flash(
                'success',
                trans('measurement::app.messages.family.created')
            );

            return response()->json([
                'data' => [
                    'redirect_url' => route(
                        'admin.measurement.families.edit',
                        $family->id
                    ),
                ],
            ]);

        } catch (\Exception) {

            return response()->json([
                'error'   => trans('measurement::app.messages.family.error'),
                'message' => trans('measurement::app.messages.family.error'),
            ], 500);
        }
    }

    /**
     * Show the form for editing the specified measurement family.
     */
    public function edit(int $id): Factory|View|JsonResponse|RedirectResponse
    {
        $family = $this->measurementFamilyRepository->find($id);

        if (! $family) {
            return $this->familyNotFound();
        }

        $labels = $family->labels ?? [];
        $locales = $this->localeRepository->getActiveLocales();

        $operationOptions = [
            ['value' => 'mul', 'label' => trans('measurement::app.operators.mul')],
            ['value' => 'div', 'label' => trans('measurement::app.operators.div')],
            ['value' => 'add', 'label' => trans('measurement::app.operators.add')],
            ['value' => 'sub', 'label' => trans('measurement::app.operators.sub')],
        ];

        $familyUsedInProducts = false;
        if (isset($family->units)) {
            foreach ($family->units as $unitData) {
                if (isset($unitData['code']) && $this->attributeMeasurementRepository->findWhere(['unit_code' => $unitData['code']])->count() > 0) {
                    $familyUsedInProducts = true;
                    break;
                }
            }
        }

        return view('measurement::measurement-families.edit', ['family' => $family, 'labels' => $labels, 'locales' => $locales, 'operationOptions' => $operationOptions, 'familyUsedInProducts' => $familyUsedInProducts]);
    }

    /**
     * Update the specified measurement family.
     */
    public function update(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $family = $this->measurementFamilyRepository->find($id);

        if (! $family) {
            return $this->familyNotFound();
        }

        $request->validate(MeasurementFamilyValidator::updateRules(), MeasurementFamilyValidator::messages());

        $oldLabels = $family->labels ?? [];
        $newLabels = $request->input('labels', []);
        $mergedLabels = array_merge($oldLabels, $newLabels);

        $data = [
            'labels' => $mergedLabels,
        ];

        $this->measurementFamilyRepository->update($data, $id);

        session()->flash(
            'success',
            trans('measurement::app.messages.family.updated')
        );

        return back();
    }

    /**
     * Remove the specified measurement family.
     */
    public function destroy(int $id): JsonResponse|RedirectResponse
    {
        $family = $this->measurementFamilyRepository->find($id);

        if (! $family) {
            return $this->familyNotFound();
        }

        $attributeMeasurementRepository = resolve(AttributeMeasurementRepository::class);

        $exists = $attributeMeasurementRepository
            ->findWhere(['family_code' => $family->code])
            ->count();

        if ($exists > 0) {
            return response()->json([
                'success' => false,
                'message' => trans('measurement::app.messages.family.in_use'),
            ], 400);
        }

        $this->measurementFamilyRepository->delete($id);

        return response()->json([
            'success' => true,
            'message' => trans('measurement::app.messages.family.deleted'),
        ]);
    }

    /**
     * Remove multiple measurement families. Families already deleted elsewhere are
     * skipped; when none of the selected families still exists the request fails.
     */
    public function massDelete(MassDeleteMeasurementFamilyRequest $request): JsonResponse|RedirectResponse
    {
        $ids = $request->selectedIds(MeasurementFamilyDataGrid::class);

        $attributeMeasurementRepository = resolve(AttributeMeasurementRepository::class);

        $failedFamilies = [];

        $selected = 0;

        $deleted = 0;

        foreach ($ids as $id) {
            $selected++;

            $family = $this->measurementFamilyRepository->find($id);

            if (! $family) {
                continue;
            }

            $exists = $attributeMeasurementRepository
                ->findWhere(['family_code' => $family->code])
                ->count();

            if ($exists > 0) {
                $failedFamilies[] = $family->code;

                continue;
            }

            $this->measurementFamilyRepository->delete($id);

            $deleted++;
        }

        if ($selected === 0) {
            return response()->json([
                'success' => false,
                'message' => trans('measurement::app.messages.unit.no_items_selected'),
            ], 400);
        }

        if ($failedFamilies !== []) {
            return response()->json([
                'success'         => false,
                'message'         => trans('measurement::app.messages.family.partially_deleted'),
                'failed_families' => $failedFamilies,
            ], 400);
        }

        if ($deleted === 0) {
            return $this->familyNotFound();
        }

        return response()->json([
            'success' => true,
            'message' => trans('measurement::app.messages.family.deleted'),
        ]);
    }

    /**
     * Answer a request for a family that no longer exists: a 404 for JSON callers,
     * otherwise a redirect to the families listing with an error flash.
     */
    private function familyNotFound(): JsonResponse|RedirectResponse
    {
        return $this->respondError(trans('measurement::app.messages.family.not_found'), JsonResponse::HTTP_NOT_FOUND, route('admin.measurement.families.index'));
    }
}
