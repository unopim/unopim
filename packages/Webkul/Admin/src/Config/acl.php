<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    |
    | All ACLs related to dashboard will be placed here.
    |
    */
    [
        'key'   => 'dashboard',
        'name'  => 'admin::app.acl.dashboard',
        'route' => 'admin.dashboard.index',
        'sort'  => 1,
    ], [
        'key'   => 'dashboard',
        'name'  => 'admin::app.acl.dashboard',
        'route' => 'admin.dashboard.stats',
        'sort'  => 1,
    ], [
        'key'   => 'dashboard',
        'name'  => 'admin::app.acl.dashboard',
        'route' => 'admin.dashboard.completeness.data',
        'sort'  => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | Catalog
    |--------------------------------------------------------------------------
    |
    | All ACLs related to catalog will be placed here.
    |
    */
    [
        'key'   => 'catalog',
        'name'  => 'admin::app.acl.catalog',
        'route' => 'admin.catalog.index',
        'sort'  => 3,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.index',
        'sort'   => 1,
    ], [
        'key'   => 'catalog.products.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.products.store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.products.copy',
        'name'  => 'admin::app.acl.copy',
        'route' => 'admin.catalog.products.copy',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.products.edit',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.products.update',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.products.attribute_groups',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.products.attribute_group_fields',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.products.template_suggestions',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.products.template_preview',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.products.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.products.delete',
        'sort'  => 4,
    ], [
        'key'   => 'catalog.products.mass_update',
        'name'  => 'admin::app.acl.mass-update',
        'route' => 'admin.catalog.products.mass_update',
        'sort'  => 5,
    ], [
        'key'   => 'catalog.products.mass_delete',
        'name'  => 'admin::app.acl.mass-delete',
        'route' => 'admin.catalog.products.mass_delete',
        'sort'  => 6,
    ], [
        'key'   => 'catalog.products.quick_export',
        'name'  => 'admin::app.acl.quick-export',
        'route' => 'admin.catalog.products.quick-export',
        'sort'  => 8,
    ], [
        'key'   => 'catalog.products.quick_export',
        'name'  => 'admin::app.acl.quick-export',
        'route' => 'admin.catalog.products.quick-export.queue',
        'sort'  => 8,
    ], [
        'key'   => 'catalog.products.quick_export',
        'name'  => 'admin::app.acl.quick-export',
        'route' => 'admin.catalog.products.quick-export.download',
        'sort'  => 8,
    ], [
        'key'   => 'catalog.products.bulk_edit',
        'name'  => 'admin::app.acl.bulk-edit',
        'route' => 'admin.catalog.products.bulk-edit.save',
        'sort'  => 7,
    ], [
        'key'   => 'catalog.products.bulk_edit',
        'name'  => 'admin::app.acl.bulk-edit',
        'route' => 'admin.catalog.products.bulk-edit.save-media',
        'sort'  => 7,
    ], [
        'key'   => 'catalog.products.bulk_edit',
        'name'  => 'admin::app.acl.bulk-edit',
        'route' => 'admin.catalog.products.bulkedit',
        'sort'  => 7,
    ], [
        'key'   => 'catalog.products.bulk_edit',
        'name'  => 'admin::app.acl.bulk-edit',
        'route' => 'admin.catalog.bulkedit.attributes.fetch-all',
        'sort'  => 7,
    ], [
        'key'   => 'catalog.products.bulk_edit',
        'name'  => 'admin::app.acl.bulk-edit',
        'route' => 'admin.catalog.products.bulkedit.filters',
        'sort'  => 7,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.check-variant',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.categories.tree',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.categories',
        'module' => 'pim',
        'name'   => 'admin::app.acl.categories',
        'route'  => 'admin.catalog.categories.index',
        'sort'   => 2,
    ], [
        'key'   => 'catalog.categories.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.categories.create',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.categories.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.categories.store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.categories.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.categories.edit',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.categories.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.categories.update',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.categories.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.categories.delete',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.categories.mass_delete',
        'name'  => 'admin::app.acl.mass-delete',
        'route' => 'admin.catalog.categories.mass_delete',
        'sort'  => 4,
    ], [
        'key'    => 'catalog.category_fields',
        'module' => 'pim',
        'name'   => 'admin::app.acl.category_fields',
        'route'  => 'admin.catalog.category_fields.index',
        'sort'   => 3,
    ], [
        'key'   => 'catalog.category_fields.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.category_fields.create',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.category_fields.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.category_fields.store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.category_fields.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.category_fields.edit',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.category_fields.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.category_fields.update',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.category_fields.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.category_fields.delete',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.category_fields.mass_update',
        'name'  => 'admin::app.acl.mass-update',
        'route' => 'admin.catalog.category_fields.mass_update',
        'sort'  => 4,
    ], [
        'key'   => 'catalog.category_fields.mass_delete',
        'name'  => 'admin::app.acl.mass-delete',
        'route' => 'admin.catalog.category_fields.mass_delete',
        'sort'  => 5,
    ], [
        'key'    => 'catalog.association_types',
        'module' => 'pim',
        'name'   => 'admin::app.acl.association_types',
        'route'  => 'admin.catalog.association_types.index',
        'sort'   => 4,
    ], [
        'key'   => 'catalog.association_types.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.association_types.store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.association_types.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.association_types.edit',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.association_types.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.association_types.update',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.association_types.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.association_types.delete',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.association_types.mass_update',
        'name'  => 'admin::app.acl.mass-update',
        'route' => 'admin.catalog.association_types.mass_update',
        'sort'  => 4,
    ], [
        'key'   => 'catalog.association_types.mass_delete',
        'name'  => 'admin::app.acl.mass-delete',
        'route' => 'admin.catalog.association_types.mass_delete',
        'sort'  => 5,
    ], [
        'key'   => 'catalog.attributes',
        'name'  => 'admin::app.acl.attributes',
        'route' => 'admin.catalog.attributes.index',
        'sort'  => 5,
    ], [
        'key'   => 'catalog.attributes.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.attributes.create',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.attributes.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.attributes.store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attributes.edit',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attributes.update',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attributes.options.store',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attributes.options.update',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attributes.options.delete',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attributes.options.update_sort',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attributes.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.attributes.delete',
        'sort'  => 3,
    ], [
        'key'   => 'catalog.attributes.mass_delete',
        'name'  => 'admin::app.acl.mass-delete',
        'route' => 'admin.catalog.attributes.mass_delete',
        'sort'  => 4,
    ], [
        'key'   => 'catalog.attribute_groups',
        'name'  => 'admin::app.acl.attribute-groups',
        'route' => 'admin.catalog.attribute.groups.index',
        'sort'  => 6,
    ], [
        'key'   => 'catalog.attribute_groups.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.attribute.groups.create',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.attribute_groups.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.attribute.groups.store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.attribute_groups.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.attribute.groups.quick-store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.attribute_groups.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attribute.groups.edit',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attribute_groups.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attribute.groups.update',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.attribute_groups.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.attribute.groups.delete',
        'sort'  => 3,
    ], [
        'key'    => 'catalog.families',
        'module' => 'pim',
        'name'   => 'admin::app.acl.attribute-families',
        'route'  => 'admin.catalog.families.index',
        'sort'   => 7,
    ], [
        'key'   => 'catalog.families.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.catalog.families.store',
        'sort'  => 1,
    ], [
        'key'   => 'catalog.families.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.families.edit',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.families.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.families.update',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.families.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.families.groups',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.families.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.families.group-attributes',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.families.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.families.delete',
        'sort'  => 3,
    ], [
        'key'             => 'catalog.families.variant-structures',
        'name'            => 'admin::app.acl.variant-structures',
        'route'           => 'admin.catalog.families.variant-structures.index',
        'sort'            => 4,
        'also_authorizes' => ['admin.catalog.families.edit'],
    ], [
        'key'   => 'catalog.families.variant-structures.create',
        'name'  => 'admin::app.acl.create',
        'route' => null,
        'sort'  => 1,
    ], [
        'key'   => 'catalog.families.variant-structures.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.families.variant-structures.edit',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.families.variant-structures.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.families.variant-structures.save',
        'sort'  => 2,
    ], [
        'key'   => 'catalog.families.variant-structures.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.catalog.families.variant-structures.delete',
        'sort'  => 3,
    ], [
        'key'             => 'catalog.families.completeness',
        'name'            => 'admin::app.acl.completeness',
        'route'           => 'admin.catalog.families.completeness.edit',
        'sort'            => 5,
        'also_authorizes' => ['admin.catalog.families.edit'],
    ], [
        'key'   => 'catalog.families.completeness',
        'name'  => 'admin::app.acl.completeness',
        'route' => 'admin.catalog.families.completeness.update',
        'sort'  => 5,
    ], [
        'key'   => 'catalog.families.completeness',
        'name'  => 'admin::app.acl.completeness',
        'route' => 'admin.catalog.families.completeness.mass_update',
        'sort'  => 5,
    ], [
        'key'   => 'history',
        'name'  => 'admin::app.acl.history',
        'route' => 'admin.history.index',
        'sort'  => 10,
    ], [
        'key'   => 'history.view',
        'name'  => 'admin::app.acl.view',
        'route' => 'admin.history.view',
        'sort'  => 1,
    ], [
        'key'   => 'history.view',
        'name'  => 'admin::app.acl.view',
        'route' => 'admin.history.version.view',
        'sort'  => 1,
    ], [
        'key'   => 'history.view',
        'name'  => 'admin::app.acl.view',
        'route' => 'admin.history.version.restore',
        'sort'  => 1,
    ], [
        'key'   => 'history.view',
        'name'  => 'admin::app.acl.view',
        'route' => 'admin.history.version.delete',
        'sort'  => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuration
    |--------------------------------------------------------------------------
    |
    | All acl related to configuration tabs should be placed here.
    |
    */
    [
        'key'    => 'data_transfer',
        'name'   => 'admin::app.acl.data-transfer',
        'route'  => 'admin.settings.data_transfer.tracker.index',
        'sort'   => 8,
    ], [
        'key'             => 'data_transfer.job_tracker',
        'name'            => 'admin::app.acl.tracker',
        'route'           => 'admin.settings.data_transfer.tracker.index',
        'sort'            => 1,
        'also_authorizes' => [
            'admin.settings.data_transfer.imports.stats',
            'admin.settings.data_transfer.jobs.stats',
        ],
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.index',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.data_transfer.imports.create',
        'sort'  => 1,
    ], [
        'key'   => 'data_transfer.imports.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.data_transfer.imports.store',
        'sort'  => 1,
    ], [
        'key'   => 'data_transfer.imports.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.imports.edit',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.imports.update',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.imports.upload_images_zip',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.imports.cancel',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.imports.pause',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.imports.resume',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.jobs.pause',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.jobs.resume',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.jobs.cancel',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.imports.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.data_transfer.imports.delete',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.imports.import_now',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.index',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.data_transfer.exports.create',
        'sort'  => 1,
    ], [
        'key'   => 'data_transfer.export.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.data_transfer.exports.store',
        'sort'  => 1,
    ], [
        'key'   => 'data_transfer.export.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.exports.edit',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.export.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.exports.update',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.export.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.data_transfer.exports.delete',
        'sort'  => 3,
    ], [
        'key'             => 'data_transfer.export.execute',
        'name'            => 'admin::app.acl.execute',
        'route'           => 'admin.settings.data_transfer.exports.export_now',
        'sort'            => 4,
        'also_authorizes' => [
            'admin.settings.data_transfer.imports.pause',
            'admin.settings.data_transfer.imports.resume',
            'admin.settings.data_transfer.imports.cancel',
            'admin.settings.data_transfer.jobs.pause',
            'admin.settings.data_transfer.jobs.resume',
            'admin.settings.data_transfer.jobs.cancel',
        ],
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.index_data',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.import-view',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.link',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.stats',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.download',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.download_error_report',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.download_sample',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.download_sample_zip',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.imports.validate',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.imports.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.imports.start',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.export.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.exports.index_data',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.export-view',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.exports.link',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.stats',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.download',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.download_error_report',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.download_sample',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.download_sample_zip',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.filters.attribute_families',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.filters.attributes',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.filters.categories',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.filters.channels',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.filters.currencies',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export',
        'name'  => 'admin::app.acl.exports',
        'route' => 'admin.settings.data_transfer.exports.filters.locales',
        'sort'  => 3,
    ], [
        'key'   => 'data_transfer.export.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.exports.validate',
        'sort'  => 2,
    ], [
        'key'   => 'data_transfer.export.execute',
        'name'  => 'admin::app.acl.execute',
        'route' => 'admin.settings.data_transfer.exports.start',
        'sort'  => 4,
    ], [
        'key'   => 'data_transfer.job_tracker',
        'name'  => 'admin::app.acl.tracker',
        'route' => 'admin.settings.data_transfer.tracker.view',
        'sort'  => 1,
    ], [
        'key'   => 'data_transfer.job_tracker',
        'name'  => 'admin::app.acl.tracker',
        'route' => 'admin.settings.data_transfer.tracker.download',
        'sort'  => 1,
    ], [
        'key'   => 'data_transfer.job_tracker',
        'name'  => 'admin::app.acl.tracker',
        'route' => 'admin.settings.data_transfer.tracker.archive.download',
        'sort'  => 1,
    ], [
        'key'   => 'data_transfer.job_tracker',
        'name'  => 'admin::app.acl.tracker',
        'route' => 'admin.settings.data_transfer.tracker.log.download',
        'sort'  => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    |
    | All ACLs related to settings will be placed here.
    |
    */
    [
        'key'   => 'settings',
        'name'  => 'admin::app.acl.settings',
        'route' => 'admin.settings.users.index',
        'sort'  => 8,
    ], [
        'key'   => 'settings.locales',
        'name'  => 'admin::app.acl.locales',
        'route' => 'admin.settings.locales.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.locales.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.locales.store',
        'sort'  => 1,
    ], [
        'key'   => 'settings.locales.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.locales.edit',
        'sort'  => 2,
    ], [
        'key'   => 'settings.locales.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.locales.update',
        'sort'  => 2,
    ], [
        'key'   => 'settings.locales.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.locales.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.locales.mass_update',
        'name'  => 'admin::app.acl.mass-update',
        'route' => 'admin.settings.locales.mass_update',
        'sort'  => 4,
    ], [
        'key'   => 'settings.locales.mass_delete',
        'name'  => 'admin::app.acl.mass-delete',
        'route' => 'admin.settings.locales.mass_delete',
        'sort'  => 5,
    ], [
        'key'   => 'settings.currencies',
        'name'  => 'admin::app.acl.currencies',
        'route' => 'admin.settings.currencies.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.currencies.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.currencies.create',
        'sort'  => 1,
    ], [
        'key'   => 'settings.currencies.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.currencies.store',
        'sort'  => 1,
    ], [
        'key'   => 'settings.currencies.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.currencies.edit',
        'sort'  => 2,
    ], [
        'key'   => 'settings.currencies.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.currencies.update',
        'sort'  => 2,
    ], [
        'key'   => 'settings.currencies.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.currencies.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.currencies.mass_update',
        'name'  => 'admin::app.acl.mass-update',
        'route' => 'admin.settings.currencies.mass_update',
        'sort'  => 4,
    ], [
        'key'   => 'settings.currencies.mass_delete',
        'name'  => 'admin::app.acl.mass-delete',
        'route' => 'admin.settings.currencies.mass_delete',
        'sort'  => 5,
    ], [
        'key'   => 'settings.channels',
        'name'  => 'admin::app.acl.channels',
        'route' => 'admin.settings.channels.index',
        'sort'  => 5,
    ], [
        'key'   => 'settings.channels.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.channels.create',
        'sort'  => 1,
    ], [
        'key'   => 'settings.channels.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.channels.store',
        'sort'  => 1,
    ], [
        'key'   => 'settings.channels.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.channels.edit',
        'sort'  => 2,
    ], [
        'key'   => 'settings.channels.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.channels.update',
        'sort'  => 2,
    ], [
        'key'   => 'settings.channels.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.channels.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.users',
        'name'  => 'admin::app.acl.user-management',
        'route' => 'admin.settings.users.index',
        'sort'  => 6,
    ], [
        'key'   => 'settings.users.users',
        'name'  => 'admin::app.acl.users',
        'route' => 'admin.settings.users.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.users.users.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.users.store',
        'sort'  => 1,
    ], [
        'key'   => 'settings.users.users.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.users.edit',
        'sort'  => 2,
    ], [
        'key'   => 'settings.users.users.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.users.update',
        'sort'  => 2,
    ], [
        'key'   => 'settings.users.users.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.users.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.users.users.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.users.destroy',
        'sort'  => 3,
    ], [
        'key'   => 'settings.roles',
        'name'  => 'admin::app.acl.roles',
        'route' => 'admin.settings.roles.index',
        'sort'  => 7,
    ], [
        'key'   => 'settings.roles.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.roles.create',
        'sort'  => 1,
    ], [
        'key'   => 'settings.roles.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.roles.store',
        'sort'  => 1,
    ], [
        'key'   => 'settings.roles.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.roles.edit',
        'sort'  => 2,
    ], [
        'key'   => 'settings.roles.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.roles.update',
        'sort'  => 2,
    ], [
        'key'   => 'settings.roles.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.roles.delete',
        'sort'  => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuration
    |--------------------------------------------------------------------------
    |
    | All acl related to configuration tabs should be placed here.
    |
    */
    [
        'key'    => 'configuration',
        'name'   => 'admin::app.acl.configuration',
        'route'  => 'admin.configuration.integrations.index',
        'sort'   => 10,
    ], [
        'key'    => 'configuration',
        'name'   => 'admin::app.acl.configuration',
        'route'  => 'admin.configuration.search',
        'sort'   => 10,
    ], [
        'key'    => 'configuration',
        'name'   => 'admin::app.acl.configuration',
        'route'  => 'admin.configuration.store',
        'sort'   => 10,
    ], [
        'key'    => 'configuration',
        'name'   => 'admin::app.acl.configuration',
        'route'  => 'admin.configuration.download',
        'sort'   => 10,
    ], [
        'key'    => 'configuration',
        'name'   => 'admin::app.acl.configuration',
        'route'  => 'admin.configuration.edit',
        'sort'   => 10,
    ], [
        'key'    => 'configuration',
        'name'   => 'admin::app.acl.configuration',
        'route'  => 'admin.magic_ai.channel_locales',
        'sort'   => 10,
    ], [
        'key'   => 'configuration.integrations',
        'name'  => 'admin::app.acl.integrations',
        'route' => 'admin.configuration.integrations.index',
        'sort'  => 2,
    ], [
        'key'   => 'configuration.integrations.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.configuration.integrations.create',
        'sort'  => 1,
    ], [
        'key'   => 'configuration.integrations.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.configuration.integrations.store',
        'sort'  => 1,
    ], [
        'key'   => 'configuration.integrations.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.configuration.integrations.edit',
        'sort'  => 2,
    ], [
        'key'   => 'configuration.integrations.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.configuration.integrations.update',
        'sort'  => 2,
    ], [
        'key'   => 'configuration.integrations.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.configuration.integrations.generate_key',
        'sort'  => 2,
    ], [
        'key'   => 'configuration.integrations.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.configuration.integrations.re_generate_secret_key',
        'sort'  => 2,
    ], [
        'key'   => 'configuration.integrations.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.configuration.integrations.re_generate_password',
        'sort'  => 2,
    ], [
        'key'   => 'configuration.integrations.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.configuration.integrations.delete',
        'sort'  => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Help
    |--------------------------------------------------------------------------
    |
    | ACL related to the help & resources page.
    |
    */
    [
        'key'   => 'help',
        'name'  => 'admin::app.acl.help',
        'route' => 'admin.help.index',
        'sort'  => 99999,
    ],

    /*
    |--------------------------------------------------------------------------
    | System Configuration
    |--------------------------------------------------------------------------
    |
    */
    [
        'key'   => 'configuration.system_information',
        'name'  => 'admin::app.acl.system-information',
        'route' => 'admin.configuration.system.information',
        'sort'  => 3,
    ], [
        'key'   => 'configuration.system_settings',
        'name'  => 'admin::app.acl.system-settings',
        'route' => 'admin.settings.system.index',
        'sort'  => 4,
    ], [
        'key'   => 'configuration.system_settings',
        'name'  => 'admin::app.acl.system-settings',
        'route' => 'admin.settings.system.edit',
        'sort'  => 4,
    ], [
        'key'   => 'configuration.system_settings',
        'name'  => 'admin::app.acl.system-settings',
        'route' => 'admin.settings.system.update',
        'sort'  => 4,
    ], [
        'key'   => 'configuration.system_settings.appearance',
        'name'  => 'admin::app.settings.appearance.title',
        'route' => 'admin.settings.appearance.index',
        'sort'  => 1,
    ], [
        'key'   => 'configuration.system_settings.appearance',
        'name'  => 'admin::app.settings.appearance.title',
        'route' => 'admin.settings.appearance.update',
        'sort'  => 1,
    ], [
        /**
         * Routeless section permissions: these rows share the generic system
         * settings editor route, so access is enforced per-row in
         * SystemSettingsController against each hub row's `acl`.
         */
        'key'   => 'configuration.system_settings.email',
        'name'  => 'admin::app.settings.system-settings.email.title',
        'route' => null,
        'sort'  => 2,
    ], [
        'key'   => 'configuration.system_settings.debug',
        'name'  => 'admin::app.settings.system-settings.debug.title',
        'route' => null,
        'sort'  => 3,
    ], [
        'key'   => 'configuration.system_settings.microsoft_sso',
        'name'  => 'admin::app.settings.system-settings.microsoft-sso.title',
        'route' => null,
        'sort'  => 4,
    ], [
        'key'   => 'configuration.system_settings.platform',
        'name'  => 'admin::app.configuration.index.general.platform.title',
        'route' => null,
        'sort'  => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sub-action route coverage
    |--------------------------------------------------------------------------
    |
    | Ajax/child endpoints that belong to a feature but were previously
    | unmapped — the Bouncer middleware auto-gates a route only when its name
    | is registered here, so these bind each helper route to its feature's
    | existing permission. Generic cross-feature fetchers (option lookups,
    | datagrid infra, editor uploads) are intentionally left open.
    |
    */
    [
        'key'   => 'catalog.attributes',
        'name'  => 'admin::app.acl.attributes',
        'route' => 'admin.catalog.attributes.options.index',
        'sort'  => 4,
    ], [
        'key'   => 'catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.attributes.options.edit',
        'sort'  => 2,
    ], [
        'key'    => 'catalog.categories',
        'module' => 'pim',
        'name'   => 'admin::app.acl.categories',
        'route'  => 'admin.catalog.categories.children.tree',
        'sort'   => 2,
    ], [
        'key'    => 'catalog.categories',
        'module' => 'pim',
        'name'   => 'admin::app.acl.categories',
        'route'  => 'admin.catalog.categories.search',
        'sort'   => 2,
    ], [
        'key'    => 'catalog.category_fields',
        'module' => 'pim',
        'name'   => 'admin::app.acl.category_fields',
        'route'  => 'admin.catalog.category_fields.options',
        'sort'   => 3,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.search',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.filterable_attributes',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.variant_children',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.configurable_variants',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.grid_views.index',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.grid_views.store',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.products.grid_views.delete',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.product.get_attribute',
        'sort'   => 1,
    ], [
        'key'    => 'catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.catalog.product.get_locale',
        'sort'   => 1,
    ], [
        'key'   => 'catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.catalog.products.variant_node.create',
        'sort'  => 3,
    ],
];
