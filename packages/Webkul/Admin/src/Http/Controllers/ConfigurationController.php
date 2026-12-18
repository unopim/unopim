<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Admin\Http\Controllers\Concerns\RejectsUndeclaredUploads;
use Webkul\Admin\Http\Requests\ConfigurationForm;
use Webkul\Admin\Http\Requests\ConfigurationSearchForm;
use Webkul\Admin\SystemSettings;
use Webkul\Core\Contracts\Validator\ConfigValidator;
use Webkul\Core\Platform\ModuleGate;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Core\Tree;

class ConfigurationController extends Controller
{
    use RejectsUndeclaredUploads;

    /**
     * Tree instance.
     *
     * @var Tree
     */
    protected $configTree;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected CoreConfigRepository $coreConfigRepository,
        protected SystemSettings $systemSettings
    ) {
        $this->prepareConfigTree();
    }

    /**
     * Prepares config tree.
     *
     * @return void
     */
    public function prepareConfigTree()
    {
        $tree = Tree::create();

        foreach (app(ModuleGate::class)->filter((array) config('core', [])) as $item) {
            $tree->add($item);
        }

        $tree->items = core()->sortItems($tree->items);

        $this->configTree = $tree;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): View|RedirectResponse
    {
        $this->enforceSectionAccess(
            $this->systemSettings->aclKeysForConfigGroup($this->requestedGroupKey())
        );

        $groups = Arr::get(
            $this->configTree->items,
            request()->route('slug').'.children.'.request()->route('slug2').'.children'
        );

        if ($groups) {
            return view('admin::configuration.edit', [
                'config' => $this->configTree,
                'groups' => $groups,
            ]);
        }

        if (! $groups) {
            return back();
        }

        return view('admin::configuration.index', ['config' => $this->configTree]);
    }

    /**
     * Display a listing of the resource.
     */
    public function search(ConfigurationSearchForm $request): JsonResponse
    {
        $results = $this->coreConfigRepository->search($this->configTree->items, $request->validated('query'));

        return new JsonResponse([
            'data' => $results,
        ]);
    }

    /** Config group addressed by the request slugs. */
    protected function requestedGroupKey(): string
    {
        return implode('.', array_filter([
            request()->route('slug'),
            request()->route('slug2'),
        ]));
    }

    /**
     * @param  array<int, string>  $aclKeys
     */
    protected function enforceSectionAccess(array $aclKeys): void
    {
        foreach ($aclKeys as $aclKey) {
            abort_unless(app(ModuleGate::class)->allowsKey($aclKey), 404);

            abort_unless(
                bouncer()->hasPermission($aclKey),
                403,
                trans('admin::app.errors.403.message')
            );
        }
    }

    /**
     * Restrict the persisted payload to declared config fields, so a crafted
     * request cannot write arbitrary/undeclared core-config codes. When the group
     * is addressed via the URL slug, the allow-list is further narrowed to that
     * section and its descendants (e.g. general.magic_ai edits
     * general.magic_ai.settings/.translation/...); the legacy slug-less post
     * (Magic AI) falls back to all declared fields.
     *
     * @return array<string, mixed>
     */
    protected function allowedConfig(ConfigurationForm $request, string $groupKey): array
    {
        $allowed = [];

        foreach (config('core') as $section) {
            $key = $section['key'] ?? null;

            if ($key === null) {
                continue;
            }

            if ($groupKey !== '' && $key !== $groupKey && ! str_starts_with((string) $key, $groupKey.'.')) {
                continue;
            }

            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (! empty($field['name'])) {
                    $allowed[] = $key.'.'.$field['name'];
                }
            }
        }

        /** @var array<string, mixed> $payload */
        $payload = [];

        foreach (Arr::dot($request->except(['_token', 'admin_locale'])) as $code => $value) {
            $matches = collect($allowed)->contains(
                fn ($allowedCode) => $code === $allowedCode || str_starts_with($code, $allowedCode.'.')
            );

            if ($matches) {
                Arr::set($payload, $code, $value);
            }
        }

        foreach (['locale', 'channel'] as $scope) {
            if ($request->filled($scope)) {
                $payload[$scope] = $request->input($scope);
            }
        }

        return $payload;
    }

    public function store(ConfigurationForm $request): RedirectResponse
    {
        $groupKey = $this->requestedGroupKey();

        $payload = $this->allowedConfig($request, $groupKey);

        $this->enforceSectionAccess(
            $this->systemSettings->aclKeysForConfigCodes(array_keys(Arr::dot($payload)))
        );

        $this->rejectUndeclaredUploads($request, collect((array) config('core'))
            ->flatMap(fn (array $section): array => isset($section['key']) ? $this->fileFieldCodes($section) : [])
            ->all());

        try {
            $data = $request->all();

            $postedCodes = array_keys(Arr::dot($payload));

            foreach (config('core') as $section) {
                $sectionKey = (string) ($section['key'] ?? '');

                $ownsPostedCode = $sectionKey !== '' && collect($postedCodes)->contains(
                    fn (string $code): bool => str_starts_with($code, $sectionKey.'.')
                );

                if ($sectionKey !== $groupKey && ! $ownsPostedCode) {
                    continue;
                }

                $configValidator = isset($section['validator']) ? app($section['validator']) : null;

                if ($configValidator instanceof ConfigValidator) {
                    $configValidator->validate($data);
                }
            }

            $this->coreConfigRepository->create($payload);

            session()->flash('success', trans('admin::app.configuration.index.save-message'));

            return redirect()->back();
        } catch (\Throwable $th) {
            Log::error($th->getMessage(), ['exception' => $th]);
            session()->flash('error', trans('admin::app.catalog.products.index.magic-ai-validate-error'));

            return redirect()->back();
        }
    }

    /**
     * Download the file for the specified resource.
     */
    public function download(): StreamedResponse
    {
        $fileName = 'configuration/'.request()->route('path');

        $config = $this->coreConfigRepository->findOneByField('value', $fileName);

        abort_if(! $config || ! Storage::exists($config->value), 404);

        return Storage::download($config->value);
    }
}
