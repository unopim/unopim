<?php

use Illuminate\Support\Facades\Blade;

it('shows field hints through the shared help component instead of hand written paragraphs', function (string $view, string $key, string $attributes): void {
    $source = file_get_contents(base_path('packages/Webkul/'.$view));

    expect($source)->toMatch('/<x-admin::form\.control-group\.help'.preg_quote($attributes, '/').'>\s*@lang\(\''.preg_quote($key, '/').'\'\)/');
})->with([
    'webhook secret'             => ['Webhook/src/Resources/views/webhooks/_fields.blade.php', 'webhook::app.webhooks.form.secret-hint', ''],
    'platform api url'           => ['Admin/src/Resources/views/configuration/magic-ai/platform/index.blade.php', 'admin::app.configuration.platform.fields.api-url-hint', ''],
    'platform default'           => ['Admin/src/Resources/views/configuration/magic-ai/field/platform-select.blade.php', 'admin::app.configuration.platform.fields.use-default-hint', ''],
    'passport families'          => ['ProductPassport/src/Resources/views/admin/templates/partials/builder.blade.php', 'passport::app.templates.builder.families-info', ''],
    'passport role'              => ['ProductPassport/src/Resources/views/admin/templates/partials/builder.blade.php', 'passport::app.templates.builder.role-info', ''],
    'content generation note'    => ['Admin/src/Resources/views/components/tinymce/index.blade.php', 'admin::app.components.tinymce.ai-generation.generated-content-info', ''],
    'user image'                 => ['Admin/src/Resources/views/settings/users/index.blade.php', 'admin::app.settings.users.index.create.upload-image-info', ''],
    'api key password note'      => ['AdminApi/src/Resources/views/integrations/api-keys/edit.blade.php', 'admin::app.configuration.integrations.edit.password-forgot-note', ' v-if="oauth_client_id"'],
    'field translate'            => ['Admin/src/Resources/views/catalog/products/edit/fields/translate-button.blade.php', 'admin::app.catalog.products.edit.translate.overwrite-warning', ''],
    'product translate'          => ['Admin/src/Resources/views/catalog/products/edit/more-actions/translate-action.blade.php', 'admin::app.catalog.products.edit.translate.overwrite-warning', ''],
    'attribute create templates' => ['Admin/src/Resources/views/catalog/attributes/create.blade.php', 'admin::app.catalog.attributes.create.templates-unsupported', ' v-if="! templatesSupported"'],
    'attribute edit templates'   => ['Admin/src/Resources/views/catalog/attributes/edit.blade.php', 'admin::app.catalog.attributes.create.templates-unsupported', ' v-if="! templatesSupported"'],
]);

it('shows each sso redirect uri hint through the help component', function (array $field, string $hint): void {
    $source = file_get_contents(base_path('packages/Webkul/Admin/src/Resources/views/configuration/sso-callback.blade.php'));

    expect($source)->toMatch('/<x-admin::form\.control-group\.help>\s*@lang\(\$callbackHint\)/');

    $html = view('admin::configuration.sso-callback', ['field' => $field])->render();

    expect($html)->toContain('icon-information')
        ->and($html)->toContain(e(trans($hint)));
})->with([
    'microsoft' => [[], 'admin::app.configuration.index.general.microsoft-sso.settings.redirect-uri-info'],
    'oidc'      => [['provider' => 'oidc', 'hint' => 'admin::app.configuration.index.general.oidc-sso.settings.redirect-uri-info'], 'admin::app.configuration.index.general.oidc-sso.settings.redirect-uri-info'],
]);

it('shows media field instructions through the help component and keeps their line breaks', function (): void {
    $html = Blade::render('<x-admin::media.field type="image" name="image" :instructions="$text"><span></span></x-admin::media.field>', ['text' => "First line\nSecond line"]);

    expect($html)->toContain('icon-information')
        ->and($html)->toContain('whitespace-pre-line')
        ->and($html)->toContain("First line\nSecond line");
});

it('shows the appearance image hints through the help component', function (): void {
    $this->loginAsAdmin();

    $content = $this->get(route('admin.settings.appearance.index'))->assertOk()->getContent();

    expect(substr_count($content, 'icon-information mt-0.5'))->toBeGreaterThanOrEqual(4)
        ->and($content)->toContain(trans('admin::app.settings.appearance.dark-logo-info'));
});
