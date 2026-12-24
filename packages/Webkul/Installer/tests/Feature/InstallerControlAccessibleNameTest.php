<?php

use Illuminate\Support\Facades\Blade;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Http\Controllers\InstallerController;

it('names a text control after its label', function (): void {
    expect(Blade::render('<x-installer::form.control-group.control name="db_name" label="Database Name" />'))
        ->toContain('aria-label="Database Name"');
});

it('names a select and a checkbox after their label', function (string $type): void {
    expect(Blade::render('<x-installer::form.control-group.control type="'.$type.'" name="field" label="Field Label" />'))
        ->toContain('aria-label="Field Label"');
})->with(['select', 'checkbox']);

it('binds the accessible name to a dynamic label', function (): void {
    expect(Blade::render('<x-installer::form.control-group.control name="field" ::label="fieldLabel" />'))
        ->toContain(':aria-label="fieldLabel"');
});

it('keeps an explicit accessible name and leaves hidden inputs unnamed', function (): void {
    $named = Blade::render('<x-installer::form.control-group.control name="field" label="Label" aria-label="Explicit" />');
    $hidden = Blade::render('<x-installer::form.control-group.control type="hidden" name="field" label="Label" />');

    expect($named)->toContain('aria-label="Explicit"')
        ->and(substr_count($named, 'aria-label='))->toBe(1)
        ->and($hidden)->not->toContain('aria-label');
});

it('names a control after the visible label of its group', function (string $type): void {
    $html = Blade::render('<x-installer::form.control-group><x-installer::form.control-group.label>Field</x-installer::form.control-group.label><x-installer::form.control-group.control type="'.$type.'" name="field" /></x-installer::form.control-group>');

    preg_match('/<label[^>]*\bid="([^"]+)"/', $html, $label);

    expect($label)->toHaveKey(1)
        ->and($html)->toContain('aria-labelledby="'.$label[1].'"');
})->with(['text', 'select', 'checkbox']);

it('does not carry a label over to a control in another group', function (): void {
    $html = Blade::render('<x-installer::form.control-group><x-installer::form.control-group.label>Field</x-installer::form.control-group.label></x-installer::form.control-group><x-installer::form.control-group><x-installer::form.control-group.control name="other" /></x-installer::form.control-group>');

    expect($html)->not->toContain('aria-labelledby');
});

it('renders a caller id once, on the control and not on its checkbox label', function (): void {
    $html = Blade::render('<x-installer::form.control-group.control type="checkbox" id="currency_usd" for="currency_usd" name="usd" />');

    expect(substr_count($html, 'id="currency_usd"'))->toBe(1)
        ->and($html)->toMatch('/<input[^>]*\bid="currency_usd"/')
        ->and($html)->toMatch('/<label[^>]*\bfor="currency_usd"/');
});

it('renders a translated show/hide toggle on a revealable password control', function (): void {
    $html = Blade::render('<x-installer::form.control-group.control type="password" name="password" label="Password" reveal />');

    expect($html)->toContain(':type="revealed[\'password\'] ? \'text\' : \'password\'"')
        ->and($html)->toMatch('/<button[^>]*type="button"/')
        ->and($html)->toContain(e(trans('installer::app.installer.index.create-administrator.show-password')))
        ->and($html)->toContain(e(trans('installer::app.installer.index.create-administrator.hide-password')))
        ->and($html)->toContain('@click="revealed[\'password\'] = ! revealed[\'password\']"');
});

it('reveals each password field on its own', function (): void {
    $html = Blade::render('<x-installer::form.control-group.control type="password" name="password" label="Password" reveal /><x-installer::form.control-group.control type="password" name="confirm_password" label="Confirm" reveal />');

    expect($html)->toContain('@click="revealed[\'password\'] = ! revealed[\'password\']"')
        ->and($html)->toContain('@click="revealed[\'confirm_password\'] = ! revealed[\'confirm_password\']"');
});

it('ignores reveal on a non-password control', function (): void {
    $html = Blade::render('<x-installer::form.control-group.control type="text" name="field" label="Field" reveal />');

    expect($html)->not->toContain('<button')
        ->and($html)->not->toContain('revealed')
        ->and($html)->toContain('type="text"');
});

it('does not render a toggle on a password control without reveal', function (): void {
    $html = Blade::render('<x-installer::form.control-group.control type="password" name="password" label="Password" />');

    expect($html)->not->toContain('<button')
        ->and($html)->toContain('type="password"');
});

it('renders the wizard configuration fields as searchable single selects', function (): void {
    $database = $this->partialMock(DatabaseManager::class);
    $database->shouldReceive('isWebInstallerClosed', 'isInstalled')->andReturnFalse();

    $html = app(InstallerController::class)->index()->render();

    expect($html)->not->toContain('<select')
        ->and(substr_count($html, '<v-multiselect'))->toBe(6)
        ->and(substr_count($html, ':searchable="true"'))->toBe(6)
        ->and($html)->toContain('Kolkata', 'Paris', 'en_US', 'USD');
});
