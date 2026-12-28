<?php

namespace Webkul\SmartImport\Http\Controllers;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Attribute\Contracts\AttributeFamily;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Contracts\Currency;
use Webkul\Core\Contracts\Locale;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\DataTransfer\Helpers\Formatters\EscapeFormulaOperators;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\ScopedName;
use Webkul\SmartImport\Contracts\CatalogCreator;
use Webkul\SmartImport\DataGrids\RowDataGrid;
use Webkul\SmartImport\DataGrids\SmartImportDataGrid;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Http\Requests\FixesRequest;
use Webkul\SmartImport\Http\Requests\MappingRequest;
use Webkul\SmartImport\Http\Requests\ScopeRequest;
use Webkul\SmartImport\Http\Requests\UploadRequest;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Jobs\CheckRun;
use Webkul\SmartImport\Jobs\PublishRun;
use Webkul\SmartImport\Jobs\RunJob;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Outcome;
use Webkul\SmartImport\Repositories\SmartImportRunRepository;
use Webkul\SmartImport\Services\AttributeCreator;
use Webkul\SmartImport\Services\CategoryCreator;
use Webkul\SmartImport\Services\ChannelScope;
use Webkul\SmartImport\Services\DefinitionBuilder;
use Webkul\SmartImport\Services\FamilyCreator;
use Webkul\SmartImport\Services\OptionCreator;
use Webkul\SmartImport\Services\RecipeKeeper;
use Webkul\SmartImport\Services\RunPresenter;

class SmartImportController extends Controller
{
    /**
     * Use the run repository for owned uploads and conditional state transitions.
     */
    public function __construct(
        protected SmartImportRunRepository $runs,
    ) {}

    /**
     * List the runs the admin may see.
     */
    public function index(): View|JsonResponse
    {
        $this->allow('data_transfer.smart_imports');

        if (request()->ajax()) {
            return resolve(SmartImportDataGrid::class)->toJson();
        }

        return view('smart-import::index');
    }

    /**
     * Keep the uploaded file and read it in the background.
     */
    public function store(UploadRequest $request): JsonResponse
    {
        $file = $request->file('file');

        $run = $this->runs->createFor(auth()->guard('admin')->id(), [
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'file_path' => $file->storeAs('smart-imports', Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), 'private'),
            'state'     => RunState::Uploaded,
        ]);

        $this->queueReview(new AnalyseRun($run), RunState::Failed);

        return new JsonResponse(['redirect_url' => route('admin.smart_imports.show', $run->id)]);
    }

    /**
     * Show a run with the tab it is ready for.
     */
    public function show(int $id, RunPresenter $presenter): View
    {
        $this->allow('data_transfer.smart_imports');

        $run = $this->find($id);
        $problems = $presenter->problems($run);
        $changes = $presenter->changes($run);
        $tabs = $this->tabs($run, count($problems));

        $start = match (true) {
            $run->state !== RunState::Ready      => 'columns',
            $problems !== [] || $changes !== []  => 'problems',
            default                              => 'products',
        };

        $tab = array_find(array_keys($tabs), fn (string $tab): bool => request()->has($tab))
            ?? (isset($tabs[$start]) ? $start : (string) array_key_last($tabs));

        return view('smart-import::show', [
            'run'      => $run,
            'tab'      => $tab,
            'tabs'     => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'url' => "?{$key}"], array_keys($tabs), $tabs),
            'problems' => $problems,
            'changes'  => $changes,
            'sources'  => $tab === 'problems' ? $presenter->sources($run) : [],
            'answers'  => $tab === 'problems' ? $presenter->answers($run) : [],
            ...$tab === 'columns' ? $this->mappingData($run, $presenter) : [],
        ]);
    }

    /**
     * Give the run's state for polling.
     */
    public function status(int $id, Outcome $outcome): JsonResponse
    {
        $this->allow('data_transfer.smart_imports');

        $run = $this->find($id);

        $outcome->record($run);

        return new JsonResponse([
            'label' => $run->state->label(),
            'busy'  => $run->state->isBusy(),
            'slow'  => $run->state->isBusy() && $run->updated_at->lt(now()->subMinutes((int) config('smart_import.limits.slow_minutes'))),
        ]);
    }

    /**
     * List the rows of a run.
     */
    public function rows(int $id): JsonResponse
    {
        $this->allow('data_transfer.smart_imports');

        return resolve(RowDataGrid::class)->setRun($this->find($id))->toJson();
    }

    /**
     * Rows that were not imported, or were imported without some of their images, each with its reasons; changes to existing products are no reason.
     */
    public function report(int $id, RunPresenter $presenter): StreamedResponse
    {
        $this->allow('data_transfer.smart_imports.execute');

        $run = $this->find($id);

        $labels = $presenter->labels($run);

        return response()->streamDownload(function () use ($run, $labels, $presenter): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, [trans('smart-import::app.report.row'), trans('smart-import::app.targets.sku'), trans('smart-import::app.report.reasons')], escape: '');

            $rows = $run->rows()
                ->where('generated', false)
                ->where(fn (Builder $query): Builder => $query->whereIn('status', [RowStatus::Held, RowStatus::Warning, RowStatus::Failed])
                    ->orWhere(fn (Builder $query): Builder => $query->where('status', RowStatus::Imported)->whereJsonLength('problems', '>', 0)));

            foreach ($rows->lazyById(500) as $row) {
                $reasons = array_filter($row->problems, fn (array $problem): bool => ! in_array($problem['code'], RunPresenter::CHANGE_PROBLEMS, true));

                if ($reasons === [] && $row->status === RowStatus::Imported) {
                    continue;
                }

                fputcsv($out, array_map(EscapeFormulaOperators::escapeValue(...), [
                    (string) $row->number,
                    (string) $row->sku,
                    implode(' | ', array_map(fn (array $problem): string => $presenter->describe($problem, $labels), $reasons)),
                ]), escape: '');
            }

            fclose($out);
        }, "smart-import-{$run->id}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * Download the spreadsheet used by the run, including one extracted from a ZIP.
     */
    public function file(int $id): StreamedResponse
    {
        $this->allow('data_transfer.smart_imports.execute');

        $run = $this->find($id);

        abort_unless($run->file_path && Storage::disk('private')->exists($run->file_path), 404);

        return Storage::disk('private')->download($run->file_path, $run->file_name);
    }

    /**
     * Save the column mapping and check the rows against it.
     */
    public function mapping(MappingRequest $request, int $id, DefinitionBuilder $builder, AttributeCreator $attributes): JsonResponse
    {
        $run = $this->find($id);
        $input = $request->mapping();
        $input['skipped'] = array_values(array_intersect_key(array_column($run->analysis['columns'] ?? [], 'column'), array_flip($input['skipped_indexes'])));

        if ($request->changesSheet()) {
            return $this->readSheet($run, $input['sheet']);
        }

        if ($request->changesFamily()) {
            $this->start($run, RunState::NeedsReview, $builder->forFamily($run, $input));

            return new JsonResponse([
                'message'      => trans('smart-import::app.messages.family-changed'),
                'redirect_url' => route('admin.smart_imports.show', ['id' => $run->id, 'columns' => 1]),
            ]);
        }

        abort_unless($run->isEditable(), $this->refuse(409, 'smart-import::app.errors.busy'));

        if ($input['create_attributes'] || $input['create_indexes'] !== [] || (AttributeCreator::isAllowed() && $attributes->needsMedia($run, $input['family']))) {
            $input = [...$input, ...$attributes->create($run, $input)];
        }

        return $this->check($run, $builder->fromColumns($run, $input));
    }

    /**
     * Give the run's channel the locale or currency the file is in, then read the file again with it.
     */
    public function scope(ScopeRequest $request, int $id, ChannelScope $scope): JsonResponse
    {
        $run = $this->find($id);

        abort_if($run->definition === null || ! $run->isEditable(), $this->refuse(409, 'smart-import::app.errors.busy'));

        $kind = (string) $request->validated('kind');
        $code = (string) $request->validated('code');
        $channel = (string) $run->definition['defaults']['channel'];

        abort_unless(($scope->missing($run->analysis['detected'] ?? [], $channel)[$kind] ?? null) === $code, $this->refuse(422, 'smart-import::app.errors.scope-not-needed'));

        $scope->add($channel, $kind, $code, $request->boolean('replace'));

        return $this->readSheet($run, (string) ($run->definition['source']['sheet'] ?? ''), trans("smart-import::app.messages.{$kind}-added", ['code' => $code, 'channel' => $channel]));
    }

    /**
     * Apply the fixes the user chose and check the rows again.
     */
    public function fixes(FixesRequest $request, int $id, DefinitionBuilder $builder, OptionCreator $options): JsonResponse
    {
        $run = $this->find($id);

        abort_if($run->definition === null || ! $run->isEditable(), $this->refuse(409, 'smart-import::app.errors.busy'));

        if ($request->boolean('create_options')) {
            $this->allow('catalog.attributes.edit');

            $options->create($run, array_values($request->validated('fixes', [])));
        }

        $creators = [];

        if ($request->boolean('create_categories')) {
            $this->allow(CategoryCreator::PERMISSION);

            $creators[] = CategoryCreator::class;
        }

        if ($request->boolean('create_families')) {
            $this->allow(FamilyCreator::PERMISSION);

            $creators[] = FamilyCreator::class;
        }

        return $this->check($run, $builder->withFixes(
            $run,
            array_values($request->validated('fixes', [])),
            $request->boolean('leave_empty') && ! $request->boolean('create_options'),
            $request->boolean('include_warnings'),
        ), $creators);
    }

    /**
     * Moving the state in one statement makes a double click start one import.
     */
    public function import(int $id, RecipeKeeper $keeper): JsonResponse
    {
        $this->allow('data_transfer.smart_imports.execute');

        $run = $this->find($id);

        abort_unless(($run->totals['ready'] ?? 0) > 0, $this->refuse(422, 'smart-import::app.errors.nothing-to-import'));
        abort_unless($this->move($run, [RunState::Ready], RunState::Importing), $this->refuse(409, 'smart-import::app.errors.busy'));

        $chain = (int) $run->chain;

        try {
            $keeper->keep($run->refresh());
            PublishRun::dispatch($run);
        } catch (\Throwable $exception) {
            $this->runs->releaseUnclaimedImport($run->id, $chain);

            throw $exception;
        }

        return new JsonResponse(['message' => trans('smart-import::app.messages.importing')]);
    }

    /**
     * Delete a run with its files.
     */
    public function destroy(int $id): JsonResponse
    {
        $this->allow('data_transfer.smart_imports.delete');

        $run = $this->find($id);

        abort_if($run->state === RunState::Importing, $this->refuse(409, 'smart-import::app.errors.busy'));

        if ($run->file_path) {
            Storage::disk('private')->delete($run->file_path);
        }

        resolve(MediaLibrary::class)->delete($run);

        $run->delete();

        return new JsonResponse(['message' => trans('smart-import::app.messages.deleted')]);
    }

    /**
     * A run is private to its owner and to admins with full access.
     */
    protected function find(int $id): SmartImportRun
    {
        $run = $this->runs->findOrFail($id);
        $admin = auth()->guard('admin')->user();

        abort_unless((int) $run->admin_id === (int) $admin->id || $admin->role?->permission_type === 'all', 404);

        return $run;
    }

    /**
     * Abort with 403 unless the admin holds the permission.
     */
    protected function allow(string $permission): void
    {
        abort_unless(bouncer()->hasPermission($permission), 403, trans('admin::app.common.unauthorized'));
    }

    /**
     * A refusal the screens can show: the exception handler answers aborts with a generic text instead.
     */
    protected function refuse(int $status, string $key): JsonResponse
    {
        return response()->json(['message' => trans($key)], $status);
    }

    /**
     * @param  array<int, RunState>  $from
     */
    protected function move(SmartImportRun $run, array $from, RunState $to): bool
    {
        return $this->runs->move($run->id, $from, $to);
    }

    /**
     * Save the definition and check the rows against it, first adding the records the creators make.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<class-string<CatalogCreator>>  $creators
     */
    protected function check(SmartImportRun $run, array $definition, array $creators = []): JsonResponse
    {
        $this->start($run, RunState::Checking, $definition);

        $this->queueReview(new CheckRun($run, creators: $creators), RunState::NeedsReview);

        return new JsonResponse([
            'message'      => trans('smart-import::app.messages.checking'),
            'redirect_url' => route('admin.smart_imports.show', $run->id),
        ]);
    }

    /**
     * Read another sheet of the workbook instead.
     */
    protected function readSheet(SmartImportRun $run, string $sheet, ?string $message = null): JsonResponse
    {
        abort_unless(in_array($sheet, $run->analysis['sheets'] ?? [], true), 404);

        $this->start($run, RunState::Uploaded, $run->definition);

        $this->queueReview(new AnalyseRun($run, $sheet), RunState::NeedsReview);

        return new JsonResponse([
            'message'      => $message ?? trans('smart-import::app.messages.reading'),
            'redirect_url' => route('admin.smart_imports.show', $run->id),
        ]);
    }

    /**
     * Restore a retryable state only while the worker has yet to claim the review.
     */
    protected function queueReview(RunJob $job, RunState $fallback): void
    {
        $run = $job->run;
        $chain = (int) $run->chain;
        $state = $run->state;

        try {
            dispatch($job);
        } catch (\Throwable $exception) {
            $run->newQuery()->whereKey($run->id)->where('chain', $chain)->where('state', $state)->update([
                'state' => $fallback,
                'error' => SmartImportRun::failure('smart-import::app.errors.unexpected'),
            ]);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>|null  $definition
     */
    protected function start(SmartImportRun $run, RunState $to, ?array $definition): void
    {
        $editable = array_filter(RunState::cases(), fn (RunState $state): bool => $state->isEditable());

        abort_unless($run->file_path && $this->move($run, $editable, $to), $this->refuse(409, 'smart-import::app.errors.busy'));

        $run->refresh();

        $analysis = $run->analysis ?? [];

        if (isset($analysis['matches'])) {
            $analysis['matches'] = $this->unchangedMatches($analysis['matches'], $run->definition['targets'] ?? [], $definition['targets'] ?? []);
        }

        $run->update(['definition' => $definition, 'analysis' => $analysis]);
    }

    /**
     * Match reasons of the columns the user left as they were; a column mapped by hand has none.
     *
     * @param  array<string, string>  $matches
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @return array<string, string>
     */
    protected function unchangedMatches(array $matches, array $before, array $after): array
    {
        $slot = fn (array $target): array => Arr::only($target, ['to', 'locale', 'channel', 'currency']);
        $was = array_map($slot, array_column($before, null, 'from'));
        $is = array_map($slot, array_column($after, null, 'from'));

        return array_filter($matches, fn (string $reason, string $column): bool => isset($is[$column]) && ($was[$column] ?? null) == $is[$column], ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Tabs of the run screen with their names; a run that is being worked on has none.
     *
     * @return array<string, string>
     */
    protected function tabs(SmartImportRun $run, int $problems): array
    {
        $isChecked = isset($run->totals['rows']) && ! $run->state->isBusy() && $run->state !== RunState::NeedsReview;

        return array_filter([
            'columns'  => $run->isEditable() && bouncer()->hasPermission('data_transfer.smart_imports.create')
                ? trans('smart-import::app.tabs.columns')
                : null,
            'problems' => $isChecked && $run->isEditable()
                ? trans('smart-import::app.tabs.problems', ['count' => $problems])
                : null,
            'products' => $isChecked
                ? trans('smart-import::app.tabs.products', ['count' => $run->rows()->count()])
                : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function mappingData(SmartImportRun $run, RunPresenter $presenter): array
    {
        $option = fn (string $value): array => ['id' => $value, 'label' => $value];

        $targets = $presenter->targets($run);
        $axes = array_intersect(resolve(DefinitionBuilder::class)->axes($run->definition['defaults']['family']), array_column($run->definition['targets'], 'to'));
        $channels = resolve(Catalog::class)->channels();
        $choices = array_column($run->definition['targets'], 'to', 'from');
        $chosen = array_column($run->definition['targets'], null, 'from');
        $skipped = array_fill_keys($run->definition['options']['skipped'] ?? [], MappingRequest::SKIP);
        $channelNames = core()->getAllChannels()->mapWithKeys(fn (Channel $channel): array => [$channel->code => $channel->name ?: $channel->code]);
        $localeNames = core()->getAllLocales()->mapWithKeys(fn (Locale $locale): array => [$locale->code => $locale->name ?: $locale->code]);
        $currencyNames = core()->getAllCurrencies()->mapWithKeys(fn (Currency $currency): array => [$currency->code => $currency->name ?: $currency->code]);
        $named = fn (callable $name): \Closure => fn (string $code): array => [...$option($code), 'name' => $name($code)];
        $settings = [
            'channel'  => array_map($named(fn (string $code): string => (string) ($channelNames[$code] ?? $code)), array_map(strval(...), array_keys($channels))),
            'locale'   => array_map($named(fn (string $code): string => (string) ($localeNames[$code] ?? $code)), collect($channels)->pluck('locales')->flatten()->unique()->values()->all()),
            'currency' => array_map($named(fn (string $code): string => (string) ($currencyNames[$code] ?? $code)), collect($channels)->pluck('currencies')->flatten()->unique()->values()->all()),
        ];

        $canCreate = AttributeCreator::isAllowed();
        $plan = $canCreate ? resolve(AttributeCreator::class)->preview($run, $run->definition['defaults']['family'], $run->definition['defaults']['currency'] ?? null, $run->definition['defaults']['locale']) : [];

        $columns = collect($run->analysis['columns'])
            ->map(fn (array $column, int $index): array => [
                ...$column,
                'target'       => ($choices + $skipped)[$column['column']] ?? null,
                'createOption' => isset($plan[$index]) ? [
                    'id'    => MappingRequest::CREATE,
                    'label' => trans($plan[$index]['exists'] ? 'smart-import::app.mapping.use-existing' : 'smart-import::app.mapping.create-new', [
                        'name' => $plan[$index]['name'],
                        'type' => trans('admin::app.catalog.attributes.create.'.$plan[$index]['type']),
                    ]),
                ] : null,
                'match'  => isset($choices[$column['column']]) ? $presenter->match($run, $column['column']) : null,
                'scope'  => Arr::only($chosen[$column['column']] ?? [], ScopedName::KINDS),
                'scopes' => $this->scopeKinds($run, $choices[$column['column']] ?? null, $settings),
            ])
            ->filter(fn (array $column): bool => $column['filled'] > 0);

        return [
            'channelNotices' => $this->channelNotices($run),
            'columns'        => $columns->sortBy(fn (array $column): bool => ! isset($choices[$column['column']])),
            'canCreate'      => $canCreate,
            'imageCount'     => count(resolve(MediaLibrary::class)->files($run)),
            'hasImageField'  => resolve(Catalog::class)->mediaAttribute($run->definition['defaults']['family']) !== null,
            'missing'        => collect($targets)->where('required', true)->whereNotIn('id', array_column($run->definition['targets'], 'to'))->pluck('label'),
            'isGrouped'      => array_intersect(['group', 'parent', 'children'], $choices) !== [],
            'targetOptions'  => collect($targets)
                ->map(fn (array $target): array => [
                    'id'          => $target['id'],
                    'label'       => $target['label'].($target['required'] ? ' *' : ''),
                    'description' => $target['kind'] === 'structural'
                        ? trans('smart-import::app.mapping.product-field')
                        : trans('smart-import::app.mapping.attribute-of-type', ['type' => trans('admin::app.catalog.attributes.create.'.$target['type'])]),
                ])
                ->prepend(['id' => MappingRequest::SKIP, 'label' => trans('smart-import::app.mapping.not-imported')]),
            'axisOptions'   => collect($targets)->whereIn('id', $axes)->map(fn (array $target): array => Arr::only($target, ['id', 'label']))->values(),
            'sheetOptions'  => array_map($option, $run->analysis['sheets'] ?? []),
            'settings'      => [
                'family'   => resolve(AttributeFamilyRepository::class)->all()
                    ->map(fn (AttributeFamily $family): array => ['id' => $family->code, 'label' => $family->name ?: $family->code])
                    ->values(),
                ...$settings,
            ],
        ];
    }

    /**
     * Scopes a column's field takes values per, when there is more than one to choose from.
     *
     * @param  array<string, list<array{id: string, label: string}>>  $settings
     * @return list<string>
     */
    protected function scopeKinds(SmartImportRun $run, ?string $target, array $settings): array
    {
        $attribute = resolve(Catalog::class)->attributes($run->definition['defaults']['family'])[$target] ?? null;

        if ($attribute === null) {
            return [];
        }

        return array_values(array_filter([
            $attribute->value_per_locale ? 'locale' : null,
            $attribute->value_per_channel ? 'channel' : null,
            $attribute->type === 'price' ? 'currency' : null,
        ], fn (?string $kind): bool => $kind !== null && count($settings[$kind]) > 1));
    }

    /**
     * Locale and currency the file is in that its channel lacks, each with what to tell and offer the user.
     *
     * @return list<array{kind: string, code: string, message: string, action: string}>
     */
    protected function channelNotices(SmartImportRun $run): array
    {
        $scope = resolve(ChannelScope::class);
        $canChange = ChannelScope::isAllowed();
        $channel = (string) $run->definition['defaults']['channel'];
        $current = implode(', ', resolve(Catalog::class)->channels()[$channel]['currencies'] ?? []);
        $notices = [];

        foreach ($scope->missing($run->analysis['detected'] ?? [], $channel) as $kind => $code) {
            $isReplacing = $kind === 'currency' && $current !== '' && $scope->replacesCurrency();
            $name = $kind === 'locale' ? (string) (resolve(LocaleRepository::class)->findOneByField('code', $code)->name ?? $code) : $code;

            $notices[] = [
                'kind'    => $kind,
                'code'    => $code,
                'message' => match (true) {
                    $kind === 'locale' => trans('smart-import::app.scope.locale', ['language' => $name, 'channel' => $channel]),
                    $isReplacing       => trans('smart-import::app.scope.currency-replace', ['currency' => $code, 'channel' => $channel, 'current' => $current]),
                    default            => trans('smart-import::app.scope.currency-add', ['currency' => $code, 'channel' => $channel]),
                }.($canChange ? '' : ' '.trans('smart-import::app.scope.ask-admin')),
                'action'  => $canChange ? trans('smart-import::app.scope.add', ['name' => $name]) : '',
                'replace' => $canChange && $isReplacing ? trans('smart-import::app.scope.use', ['name' => $name, 'current' => $current]) : '',
                'confirm' => $canChange && $isReplacing ? trans('smart-import::app.scope.replace-confirm', ['name' => $name, 'current' => $current, 'channel' => $channel]) : '',
            ];
        }

        return $notices;
    }
}
