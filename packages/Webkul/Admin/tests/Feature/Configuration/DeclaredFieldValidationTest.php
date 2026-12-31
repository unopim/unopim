<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;

const BULK_THRESHOLD_CODE = 'general.magic_ai.agentic_pim.bulk_estimate_threshold';

const MAX_TOKENS_CODE = 'general.magic_ai.settings.max_tokens';

beforeEach(fn () => $this->loginAsAdmin());

/**
 * Declare a single configuration group, addressed as general/{$group}.
 *
 * @param  array<int, array<string, mixed>>  $fields
 */
function declareConfigGroup(string $group, array $fields): void
{
    config(['core' => [
        ...config('core'),
        ['key' => 'general.'.$group, 'name' => 'Test Group', 'fields' => $fields],
    ]]);
}

it('rejects a value outside the declared rules and saves nothing', function (string $invalid): void {
    $this->postJson(route('admin.configuration.store', ['general', 'magic_ai']), Arr::undot([
        MAX_TOKENS_CODE     => '2048',
        BULK_THRESHOLD_CODE => $invalid,
    ]))
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(BULK_THRESHOLD_CODE);

    $this->assertDatabaseMissing('core_config', ['code' => BULK_THRESHOLD_CODE]);
    $this->assertDatabaseMissing('core_config', ['code' => MAX_TOKENS_CODE]);
})->with([
    'above the maximum' => '5000',
    'below the minimum' => '0',
    'not an integer'    => '2.5',
    'not a number'      => 'abc',
]);

it('saves values within the declared rules', function (string $valid): void {
    $this->postJson(route('admin.configuration.store', ['general', 'magic_ai']), Arr::undot([
        MAX_TOKENS_CODE     => '2048',
        BULK_THRESHOLD_CODE => $valid,
    ]))->assertRedirect()->assertSessionHas('success');

    $this->assertDatabaseHas('core_config', ['code' => BULK_THRESHOLD_CODE, 'value' => $valid]);
    $this->assertDatabaseHas('core_config', ['code' => MAX_TOKENS_CODE, 'value' => '2048']);
})->with(['1', '1000']);

it('applies the declared rules on every route that saves the configuration', function (string $route, array $parameters): void {
    $this->postJson(route($route, $parameters), Arr::undot([BULK_THRESHOLD_CODE => '5000']))
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(BULK_THRESHOLD_CODE);

    $this->assertDatabaseMissing('core_config', ['code' => BULK_THRESHOLD_CODE]);
})->with([
    'top level section' => ['admin.configuration.store', ['general']],
    'no section'        => ['admin.configuration.store', []],
    'magic ai'          => ['admin.magic_ai.settings.store', []],
    'agentic pim'       => ['admin.magic_ai.settings.agentic_pim.store', []],
]);

it('returns to the form with an error naming the field', function (): void {
    $title = trans('admin::app.configuration.index.general.magic-ai.agentic-pim.bulk-estimate-threshold');

    $this->from(route('admin.magic_ai.settings.index'))
        ->post(route('admin.configuration.store', ['general', 'magic_ai']), Arr::undot([BULK_THRESHOLD_CODE => '5000']))
        ->assertRedirect(route('admin.magic_ai.settings.index'))
        ->assertSessionHasErrors([
            BULK_THRESHOLD_CODE => trans('validation.max.numeric', ['attribute' => $title, 'max' => 1000]),
        ]);
});

it('ignores rules sent by the client', function (): void {
    $this->postJson(route('admin.configuration.store', ['general', 'magic_ai']), [
        ...Arr::undot([BULK_THRESHOLD_CODE => '5000']),
        'keys' => [json_encode([
            'key'    => 'general.magic_ai.agentic_pim',
            'fields' => [['name' => 'bulk_estimate_threshold', 'validation' => 'nullable']],
        ])],
    ])->assertJsonValidationErrors(BULK_THRESHOLD_CODE);
});

it('validates a value posted under a dotted key', function (array $payload): void {
    $this->postJson(route('admin.configuration.store', ['general', 'magic_ai']), $payload)
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(BULK_THRESHOLD_CODE);

    $this->assertDatabaseMissing('core_config', ['code' => BULK_THRESHOLD_CODE]);
})->with([
    'whole code'              => [[BULK_THRESHOLD_CODE => '5000']],
    'end of the code'         => [['general' => ['magic_ai.agentic_pim.bulk_estimate_threshold' => '5000']]],
    'over a valid value'      => [['general' => ['magic_ai' => ['agentic_pim' => ['bulk_estimate_threshold' => '10']]], BULK_THRESHOLD_CODE => '5000']],
    'over a removal'          => [['general' => ['magic_ai' => ['agentic_pim' => ['bulk_estimate_threshold' => ['delete' => '1']]]], BULK_THRESHOLD_CODE => '5000']],
    'hidden by its own group' => [['general' => ['magic_ai' => ['agentic_pim' => ['bulk_estimate_threshold' => '5000']]], 'general.magic_ai' => 'x']],
]);

it('leaves fields outside the posted section alone', function (): void {
    declareConfigGroup('posted_group', [['name' => 'inside', 'title' => 'Inside', 'type' => 'text', 'validation' => 'required|email']]);
    declareConfigGroup('posted_group_two', [['name' => 'outside', 'title' => 'Outside', 'type' => 'text', 'validation' => 'required|email']]);

    $this->post(route('admin.configuration.store', ['general', 'posted_group']), ['general' => [
        'posted_group'     => ['inside' => 'inside@example.com'],
        'posted_group_two' => ['outside' => 'not-an-email'],
    ]])->assertSessionHasNoErrors();

    $this->assertDatabaseHas('core_config', ['code' => 'general.posted_group.inside', 'value' => 'inside@example.com']);
    $this->assertDatabaseMissing('core_config', ['code' => 'general.posted_group_two.outside']);
});

it('requires a declared field only when it is posted', function (): void {
    declareConfigGroup('required_group', [
        ['name' => 'needed', 'title' => 'Needed', 'type' => 'text', 'validation' => 'required|integer'],
        ['name' => 'other', 'title' => 'Other', 'type' => 'text', 'validation' => 'email'],
    ]);

    $url = route('admin.configuration.store', ['general', 'required_group']);

    $this->post($url, ['general' => ['required_group' => ['other' => 'other@example.com']]])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('core_config', ['code' => 'general.required_group.other', 'value' => 'other@example.com']);
    $this->assertDatabaseMissing('core_config', ['code' => 'general.required_group.needed']);

    $this->post($url, ['general' => ['required_group' => ['needed' => '']]])
        ->assertSessionHasErrors('general.required_group.needed');
});

it('compares the limits of a number field as values', function (): void {
    declareConfigGroup('number_group', [['name' => 'size', 'title' => 'Size', 'type' => 'number', 'validation' => 'min:5|max:20']]);

    $url = route('admin.configuration.store', ['general', 'number_group']);

    $this->post($url, ['general' => ['number_group' => ['size' => '30']]])->assertSessionHasErrors('general.number_group.size');

    $this->post($url, ['general' => ['number_group' => ['size' => '12']]])->assertSessionHasNoErrors();

    $this->assertDatabaseHas('core_config', ['code' => 'general.number_group.size', 'value' => '12']);
});

it('skips rules only the browser knows and keeps the others', function (string $browserRule): void {
    declareConfigGroup('browser_group', [['name' => 'rule', 'title' => 'Rule', 'type' => 'text', 'validation' => 'required|'.$browserRule.'|email']]);

    $url = route('admin.configuration.store', ['general', 'browser_group']);

    $this->post($url, ['general' => ['browser_group' => ['rule' => 'not-an-email']]])
        ->assertSessionHasErrors('general.browser_group.rule');

    $this->post($url, ['general' => ['browser_group' => ['rule' => 'rule@example.com']]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $this->assertDatabaseHas('core_config', ['code' => 'general.browser_group.rule', 'value' => 'rule@example.com']);
})->with([
    'unknown name'      => 'max_value:10',
    'custom rule'       => 'phone',
    'missing parameter' => 'decimal',
]);

it('keeps a stored password whose mask is posted back', function (): void {
    declareConfigGroup('password_group', [['name' => 'secret', 'title' => 'Secret', 'type' => 'password', 'validation' => 'required|min:12']]);

    CoreConfig::query()->create(['code' => 'general.password_group.secret', 'value' => 'a-long-enough-secret']);

    $url = route('admin.configuration.store', ['general', 'password_group']);

    $this->post($url, ['general' => ['password_group' => ['secret' => 'short']]])
        ->assertSessionHasErrors('general.password_group.secret');

    $this->post($url, ['general' => ['password_group' => ['secret' => '********']]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $this->assertDatabaseHas('core_config', ['code' => 'general.password_group.secret', 'value' => 'a-long-enough-secret']);
});

it('validates an uploaded file and skips validation when the file is removed', function (): void {
    declareConfigGroup('file_group', [['name' => 'logo', 'title' => 'Logo', 'type' => 'image', 'validation' => 'required|mimes:png']]);

    $url = route('admin.configuration.store', ['general', 'file_group']);

    $removal = ['general' => ['file_group' => ['logo' => ['delete' => '1']]]];

    $repository = Mockery::mock(app(CoreConfigRepository::class))->makePartial();
    $repository->shouldReceive('create')->once()->with($removal);

    $this->instance(CoreConfigRepository::class, $repository);

    $this->post($url, ['general' => ['file_group' => ['logo' => UploadedFile::fake()->create('logo.pdf', 1, 'application/pdf')]]])
        ->assertSessionHasErrors('general.file_group.logo');

    $this->post($url, ['general' => ['file_group' => ['logo' => ['delete' => '', 'other' => 'logo.pdf']]]])
        ->assertSessionHasErrors('general.file_group.logo');

    $this->post($url, $removal)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');
});
