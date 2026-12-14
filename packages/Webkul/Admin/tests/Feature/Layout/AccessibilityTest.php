<?php

use Illuminate\Support\Facades\Blade;

it('offers a skip link to the focusable main content on every admin layout', function (string $route, array $parameters) {
    $this->loginAsAdmin();

    $this->get(route($route, $parameters))
        ->assertOk()
        ->assertSee('href="#main-content"', false)
        ->assertSee(trans('admin::app.components.layouts.skip-to-content'))
        ->assertSee('<main id="main-content" tabindex="-1"', false);
})->with([
    'default layout'      => ['admin.dashboard.index', []],
    'with-history layout' => ['admin.catalog.attributes.edit', [1]],
]);

it('renders modals as labelled dialogs with a keyboard reachable close control', function () {
    $this->loginAsAdmin();

    $this->get(route('admin.settings.locales.index'))
        ->assertOk()
        ->assertSee('role="dialog"', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('aria-label="'.trans('admin::app.components.modal.close').'"', false)
        ->assertSee('@keydown.enter.prevent="toggle"', false)
        ->assertSee('role="alertdialog"', false);
});

it('marks the current breadcrumb and hides the separators from screen readers', function () {
    $this->loginAsAdmin();

    $html = $this->get(route('admin.catalog.attributes.edit', 1))->assertOk()->getContent();

    expect($html)->toContain('aria-current="page"')
        ->toMatch('#aria-hidden="true"\s*>/</span>#');
});

it('aligns table text to the reading direction', function () {
    expect(Blade::render('<x-admin::table></x-admin::table>'))->toContain('text-left rtl:text-right');
});
