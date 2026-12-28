<?php

/**
 * Access rules for admin routes that no ACL entry names. A route found in
 * neither place is denied to every role without full access.
 *
 * `*` opens a route to every signed-in admin. A list of permission keys opens
 * it to a role holding any one of them. Packages add their own routes with
 * `mergeConfigFrom(..., 'route_access')`.
 */
$categoryForms = ['catalog.categories', 'catalog.categories.create', 'catalog.categories.edit'];

$productForms = ['catalog.products', 'catalog.products.create', 'catalog.products.edit'];

/**
 * Every page that renders the generic async select.
 */
$optionSources = [
    ...$productForms,
    ...$categoryForms,
    'catalog.attributes.create',
    'catalog.attributes.edit',
    'catalog.families.edit',
    'catalog.passport.template.view',
    'catalog.passport.template.create',
    'catalog.passport.template.edit',
    'data_transfer.imports.create',
    'data_transfer.imports.edit',
    'data_transfer.export.create',
    'data_transfer.export.edit',
    'ai-agent.prompt',
    'ai-agent.prompt.create',
    'ai-agent.prompt.edit',
    'configuration.webhook',
    'configuration.webhook.edit',
];

return [
    /*
     * Session, own account and notifications.
     */
    'admin.session.destroy'                   => '*',
    'admin.account.edit'                      => '*',
    'admin.account.update'                    => '*',
    'admin.acl.version'                       => '*',
    'admin.help.promo.dismiss'                => '*',
    'admin.notification.index'                => '*',
    'admin.notification.get_notification'     => '*',
    'admin.notification.viewed_notification'  => '*',
    'admin.notification.read_all'             => '*',
    'admin.configuration.magic_ai.redirect'   => '*',

    /*
     * The handler authorizes the request itself, or reads nothing stored.
     */
    'admin.media.download'   => '*',
    'admin.media.preview'    => '*',
    'admin.media.scan'       => '*',
    'admin.tinymce.upload'   => '*',
    'admin.datagrid.look_up' => '*',

    /*
     * Data behind a page.
     */
    'admin.catalog.options.fetch-all'            => $optionSources,
    'admin.vue_js_select.select.options'         => $optionSources,
    'admin.datagrid.available_columns'           => ['catalog.products'],
    'admin.catalog.products.sync'                => ['catalog.products'],
    'admin.catalog.products.completeness'        => ['catalog.products.edit'],
    'admin.catalog.association_types.search'     => ['catalog.products', 'catalog.products.edit'],
    'admin.catalog.categories.descendants'       => [...$categoryForms, 'catalog.products.edit'],
    'admin.catalog.families.groups'              => ['catalog.families.edit'],
    'admin.catalog.families.group-attributes'    => ['catalog.families.edit'],
    'admin.catalog.products.passport.preview'    => ['catalog.passport.view'],
    'measurement.attribute'                      => ['catalog.attributes.edit'],
    'admin.measurement.family.options'           => ['catalog.attributes.create', 'catalog.attributes.edit'],
    'admin.measurement.family.units'             => ['catalog.attributes.create', 'catalog.attributes.edit'],
    'admin.measurement.attribute.units'          => ['catalog.products.edit', 'catalog.products.bulk_edit'],
    'ai-agent.chat.send-async'                   => ['ai-agent'],
    'ai-agent.chat.reply'                        => ['ai-agent'],
    'ai-agent.chat.reply.cancel'                 => ['ai-agent'],
];
