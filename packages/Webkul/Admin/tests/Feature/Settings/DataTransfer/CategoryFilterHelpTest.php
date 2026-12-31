<?php

use Dom\Element;
use Dom\HTMLDocument;
use Webkul\DataTransfer\Models\JobInstances;

it('passes the configured category help to the category tree on export edit', function (): void {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.export.edit']);

    $fields = collect(config('exporters.products.filters.fields'))->map(static function (array $field): array {
        if ($field['name'] === 'categories') {
            $field['info'] = 'data_transfer::app.exporters.products.filters.identifiers-info';
        }

        return $field;
    });
    config(['exporters.products.filters.fields' => $fields->all()]);

    $profile = JobInstances::factory()->exportJob()->entityProduct()->create();
    $html = $this->get(route('admin.settings.data_transfer.exports.edit', $profile->id))->assertOk()->getContent();

    $document = HTMLDocument::createFromString($html);
    $template = $document->querySelector('#v-export-profile-edit-template-'.$profile->id);
    expect($template)->not->toBeNull();

    $form = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$template->textContent.'</body></html>');
    $fields = collect($form->querySelectorAll('v-form-field'))
        ->map(static fn (Element $element): array => json_decode($element->getAttribute(':field'), true, flags: JSON_THROW_ON_ERROR));

    expect($fields->firstWhere('type', 'category-tree')['info'] ?? null)
        ->toBe(trans('data_transfer::app.exporters.products.filters.identifiers-info'));
});
