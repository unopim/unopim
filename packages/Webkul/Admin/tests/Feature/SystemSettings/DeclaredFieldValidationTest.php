<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;

beforeEach(fn () => $this->loginAsAdmin());

it('rejects a value outside the declared rules and saves nothing', function (string $key, string $code, string $invalid, array $valid): void {
    $stored = fn (): array => CoreConfig::query()->whereIn('code', [$code, ...array_keys($valid)])->pluck('value', 'code')->all();

    $before = $stored();

    $this->putJson(route('admin.settings.system.update', $key), Arr::undot([...$valid, $code => $invalid]))
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors($code);

    $this->put(route('admin.settings.system.update', $key), Arr::undot([...$valid, $code => $invalid]))
        ->assertSessionHasErrors($code);

    expect($stored())->toEqual($before);
})->with([
    'core group'   => ['system.email', 'emails.configure.email_settings.shop_email_from', 'not-an-email', ['emails.configure.email_settings.sender_name' => 'Sender']],
    'inline group' => ['system.measurement', 'system.measurement.amount', '11', ['system.measurement.base' => '7']],
    'package rule' => ['digital_product_passport.publication', 'general.publication.settings.rate_limit', '0', ['general.publication.settings.cache_ttl' => '600']],
    'left empty'   => ['digital_product_passport.publication', 'general.publication.settings.cache_ttl', '', ['general.publication.settings.rate_limit' => '60']],
]);

it('saves values within the declared rules', function (string $key, string $code, string $valid): void {
    $this->put(route('admin.settings.system.update', $key), Arr::undot([$code => $valid]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.system.edit', $key));

    $this->assertDatabaseHas('core_config', ['code' => $code, 'value' => $valid]);
})->with([
    'email'                  => ['system.email', 'emails.configure.email_settings.shop_email_from', 'shop@example.com'],
    'highest precision'      => ['system.measurement', 'system.measurement.amount', '10'],
    'other required missing' => ['digital_product_passport.publication', 'general.publication.settings.cache_ttl', '600'],
]);

it('lets an optional field be cleared', function (): void {
    config(['core' => [
        ['key' => 'general.cleared_group', 'name' => 'Test Group', 'fields' => [['name' => 'email', 'title' => 'Email', 'type' => 'text', 'validation' => 'email']]],
    ], 'system_settings' => [
        ['key' => 'system.cleared_group', 'name' => 'Test Group', 'config_group' => 'general.cleared_group'],
    ]]);

    $this->put(route('admin.settings.system.update', 'system.cleared_group'), Arr::undot(['general.cleared_group.email' => '']))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('core_config', ['code' => 'general.cleared_group.email', 'value' => '']);
});

it('leaves fields outside the settings row alone', function (): void {
    $this->put(route('admin.settings.system.update', 'system.measurement'), Arr::undot([
        'system.measurement.amount'                       => '5',
        'emails.configure.email_settings.shop_email_from' => 'not-an-email',
    ]))->assertSessionHasNoErrors();

    $this->assertDatabaseHas('core_config', ['code' => 'system.measurement.amount', 'value' => '5']);
    $this->assertDatabaseMissing('core_config', ['value' => 'not-an-email']);
});

it('declares only rules the server can run, and defaults that pass them', function (): void {
    $fields = collect([...config('core'), ...config('system_settings')])
        ->flatMap(fn (array $section): array => $section['fields'] ?? [])
        ->filter(fn (array $field): bool => ! empty($field['validation']));

    expect($fields)->not->toBeEmpty();

    foreach ($fields as $field) {
        $rules = collect(is_array($field['validation']) ? $field['validation'] : explode('|', $field['validation']))
            ->map(fn (string $rule): mixed => class_exists($rule) ? app($rule) : $rule)
            ->all();

        $validator = fn (mixed $value) => Validator::make(['field' => $value], ['field' => $rules]);

        expect(fn () => $validator('1')->passes())->not->toThrow(Throwable::class);

        $default = app(CoreConfigRepository::class)->getDefaultValue($field);

        if ($default !== null) {
            expect($validator($default)->errors()->all())->toBe([], $field['title']);
        }
    }
});
