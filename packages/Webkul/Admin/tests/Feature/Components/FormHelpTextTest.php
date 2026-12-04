<?php

it('renders the form help text with an info icon and the given text', function () {
    $html = (string) $this->blade('<x-admin::form.control-group.help class="whitespace-pre-line">Shown under the field.</x-admin::form.control-group.help>');

    expect($html)->toContain('icon-information')
        ->and($html)->toContain('aria-hidden="true"')
        ->and($html)->toContain('Shown under the field.')
        ->and($html)->toContain('whitespace-pre-line');
});

it('shows field hints through the shared help component instead of hand written paragraphs', function (string $view, string $key) {
    $source = file_get_contents(base_path('packages/Webkul/'.$view));

    expect($source)->toMatch('/<x-admin::form\.control-group\.help[^>]*>\s*@lang\(\''.preg_quote($key, '/').'\'\)/');
})->with([
    'webhook secret'        => ['Webhook/src/Resources/views/webhooks/_fields.blade.php', 'webhook::app.webhooks.form.secret-hint'],
    'platform api url'      => ['Admin/src/Resources/views/configuration/magic-ai/platform/index.blade.php', 'admin::app.configuration.platform.fields.api-url-hint'],
    'platform default'      => ['Admin/src/Resources/views/configuration/magic-ai/field/platform-select.blade.php', 'admin::app.configuration.platform.fields.use-default-hint'],
    'sso redirect uri'      => ['Admin/src/Resources/views/configuration/microsoft-sso-callback.blade.php', 'admin::app.configuration.index.general.microsoft-sso.settings.redirect-uri-info'],
    'passport families'     => ['ProductPassport/src/Resources/views/admin/templates/partials/builder.blade.php', 'passport::app.templates.builder.families-info'],
    'passport role'         => ['ProductPassport/src/Resources/views/admin/templates/partials/builder.blade.php', 'passport::app.templates.builder.role-info'],
    'ai generated content'  => ['Admin/src/Resources/views/components/tinymce/index.blade.php', 'admin::app.components.tinymce.ai-generation.generated-content-info'],
    'user image'            => ['Admin/src/Resources/views/settings/users/index.blade.php', 'admin::app.settings.users.index.create.upload-image-info'],
    'api key password note' => ['AdminApi/src/Resources/views/integrations/api-keys/edit.blade.php', 'admin::app.configuration.integrations.edit.password-forgot-note'],
    'field translate'       => ['Admin/src/Resources/views/catalog/products/edit/fields/translate-button.blade.php', 'admin::app.catalog.products.edit.translate.overwrite-warning'],
    'product translate'     => ['Admin/src/Resources/views/catalog/products/edit/more-actions/translate-action.blade.php', 'admin::app.catalog.products.edit.translate.overwrite-warning'],
]);
