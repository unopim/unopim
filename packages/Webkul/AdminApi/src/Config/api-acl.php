<?php

return [
    [
        'key'   => 'api',
        'name'  => 'admin::app.acl.api',
        'route' => 'admin.api.channels.index',
        'sort'  => 11,
    ],

    [
        'key'   => 'api.settings',
        'name'  => 'admin::app.acl.settings',
        'route' => 'admin.api.channels.index',
        'sort'  => 1,
    ], [
        'key'   => 'api.settings.channels',
        'name'  => 'admin::app.acl.channels',
        'route' => 'admin.api.channels.index',
        'sort'  => 1,
    ], [
        'key'   => 'api.settings.channels.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.channels.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.settings.channels.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.channels.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.settings.channels.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.channels.delete',
        'sort'  => 3,
    ], [
        'key'   => 'api.settings.locales',
        'name'  => 'admin::app.acl.locales',
        'route' => 'admin.api.locales.index',
        'sort'  => 2,
    ], [
        'key'   => 'api.settings.locales.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.locales.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.settings.locales.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.locales.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.settings.locales.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.locales.delete',
        'sort'  => 3,
    ], [
        'key'   => 'api.settings.currencies',
        'name'  => 'admin::app.acl.currencies',
        'route' => 'admin.api.currencies.index',
        'sort'  => 2,
    ], [
        'key'   => 'api.settings.currencies.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.currencies.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.settings.currencies.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.currencies.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.settings.currencies.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.currencies.delete',
        'sort'  => 3,
    ],

    [
        'key'   => 'api.catalog',
        'name'  => 'admin::app.acl.catalog',
        'route' => 'admin.api.products.index',
        'sort'  => 2,
    ],

    // ── Products ────────────────────────────────────────────
    [
        'key'    => 'api.catalog.products',
        'module' => 'pim',
        'name'   => 'admin::app.acl.products',
        'route'  => 'admin.api.products.index',
        'sort'   => 1,
    ], [
        'key'   => 'api.catalog.products.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.products.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.products.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.products.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.products.delete',
        'sort'  => 3,
    ],

    // Products — PATCH maps to edit permission
    [
        'key'   => 'api.catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.products.patch',
        'sort'  => 2,
    ],

    // Configurable products — map to same product permissions
    [
        'key'   => 'api.catalog.products',
        'name'  => 'admin::app.acl.products',
        'route' => 'admin.api.configurable_products.index',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.products.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.configurable_products.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.configurable_products.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.configurable_products.patch',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.products.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.configurable_products.delete',
        'sort'  => 3,
    ],

    [
        'key'   => 'api.catalog.products',
        'name'  => 'admin::app.acl.products',
        'route' => 'admin.api.configrable_products.index',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.products.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.configrable_products.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.configrable_products.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.configrable_products.patch',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.products.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.configrable_products.delete',
        'sort'  => 3,
    ],

    // Product media uploads — require edit permission
    [
        'key'   => 'api.catalog.products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.media-files.product.store',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.products',
        'name'  => 'admin::app.acl.products',
        'route' => 'admin.api.media-files.product.get',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.products.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.media-files.product.delete',
        'sort'  => 3,
    ],

    // ── Categories ──────────────────────────────────────────
    [
        'key'    => 'api.catalog.categories',
        'module' => 'pim',
        'name'   => 'admin::app.acl.categories',
        'route'  => 'admin.api.categories.index',
        'sort'   => 2,
    ], [
        'key'   => 'api.catalog.categories.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.categories.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.categories.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.categories.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.categories.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.categories.delete',
        'sort'  => 3,
    ], [
        'key'   => 'api.catalog.categories.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.categories.patch',
        'sort'  => 2,
    ],

    // Category media uploads — require edit permission
    [
        'key'   => 'api.catalog.categories.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.media-files.category.store',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.categories',
        'name'  => 'admin::app.acl.categories',
        'route' => 'admin.api.media-files.category.get',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.categories.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.media-files.category.delete',
        'sort'  => 3,
    ],

    // ── Category Fields ─────────────────────────────────────
    [
        'key'    => 'api.catalog.category_fields',
        'module' => 'pim',
        'name'   => 'admin::app.acl.category_fields',
        'route'  => 'admin.api.category-fields.index',
        'sort'   => 3,
    ], [
        'key'              => 'api.catalog.category_fields.create',
        'admin_permission' => 'catalog.category_fields.create',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.category-fields.store',
        'sort'             => 1,
    ], [
        'key'   => 'api.catalog.category_fields.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.category-fields.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.category_fields.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.category-fields.patch',
        'sort'  => 2,
    ], [
        'key'              => 'api.catalog.category_fields.delete',
        'admin_permission' => 'catalog.category_fields.delete',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.category-fields.delete',
        'sort'             => 3,
    ],

    // Category field options — map to category_fields permissions
    [
        'key'   => 'api.catalog.category_fields',
        'name'  => 'admin::app.acl.category_fields',
        'route' => 'admin.api.category-fields_options.get',
        'sort'  => 3,
    ], [
        'key'              => 'api.catalog.category_fields.create',
        'admin_permission' => 'catalog.category_fields.edit',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.category-fields-options.store_option',
        'sort'             => 1,
    ], [
        'key'   => 'api.catalog.category_fields.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.category-fields-options.update_option',
        'sort'  => 2,
    ], [
        'key'              => 'api.catalog.category_fields.delete',
        'admin_permission' => 'catalog.category_fields.edit',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.category-fields-options.delete_option',
        'sort'             => 3,
    ],

    [
        'key'    => 'api.catalog.association_types',
        'module' => 'pim',
        'name'   => 'admin::app.acl.association_types',
        'route'  => 'admin.api.association-types.index',
        'sort'   => 3,
    ], [
        'key'   => 'api.catalog.association_types.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.association-types.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.association_types.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.association-types.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.association_types.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.association-types.patch',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.association_types.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.association-types.delete',
        'sort'  => 3,
    ],

    [
        'key'              => 'api.catalog.association_types.fields',
        'admin_permission' => 'catalog.association_types.edit',
        'name'             => 'admin::app.acl.association_type_fields',
        'route'            => 'admin.api.association-types-fields.get',
        'sort'             => 4,
    ], [
        'key'              => 'api.catalog.association_types.fields.create',
        'admin_permission' => 'catalog.association_types.edit',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.association-types-fields.store',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.association_types.fields.edit',
        'admin_permission' => 'catalog.association_types.edit',
        'name'             => 'admin::app.acl.edit',
        'route'            => 'admin.api.association-types-fields.update',
        'sort'             => 2,
    ], [
        'key'              => 'api.catalog.association_types.fields.delete',
        'admin_permission' => 'catalog.association_types.edit',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.association-types-fields.delete',
        'sort'             => 3,
    ],

    // ── Attributes ──────────────────────────────────────────
    [
        'key'   => 'api.catalog.attributes',
        'name'  => 'admin::app.acl.attributes',
        'route' => 'admin.api.attributes.index',
        'sort'  => 4,
    ], [
        'key'              => 'api.catalog.attributes.create',
        'admin_permission' => 'catalog.attributes.create',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.attributes.store',
        'sort'             => 1,
    ], [
        'key'   => 'api.catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.attributes.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.attributes.patch',
        'sort'  => 2,
    ], [
        'key'              => 'api.catalog.attributes.delete',
        'admin_permission' => 'catalog.attributes.delete',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.attributes.delete',
        'sort'             => 3,
    ],

    // Attribute options — map to attributes permissions
    [
        'key'   => 'api.catalog.attributes',
        'name'  => 'admin::app.acl.attributes',
        'route' => 'admin.api.attribute_options.get',
        'sort'  => 4,
    ], [
        'key'              => 'api.catalog.attributes.create',
        'admin_permission' => 'catalog.attributes.edit',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.attribute_options.store_option',
        'sort'             => 1,
    ], [
        'key'   => 'api.catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.attribute_options.update_option',
        'sort'  => 2,
    ], [
        'key'              => 'api.catalog.attributes.delete',
        'admin_permission' => 'catalog.attributes.edit',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.attribute_options.delete_option',
        'sort'             => 3,
    ],

    // Swatch media uploads — require attribute edit permission
    [
        'key'   => 'api.catalog.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.media-files.attribute.options.store',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.attributes',
        'name'  => 'admin::app.acl.attributes',
        'route' => 'admin.api.media-files.attribute.options.get',
        'sort'  => 4,
    ], [
        'key'              => 'api.catalog.attributes.delete',
        'admin_permission' => 'catalog.attributes.edit',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.media-files.attribute.options.delete',
        'sort'             => 3,
    ],

    // ── Attribute Groups ────────────────────────────────────
    [
        'key'   => 'api.catalog.attribute_groups',
        'name'  => 'admin::app.acl.attribute-groups',
        'route' => 'admin.api.attribute_groups.index',
        'sort'  => 5,
    ], [
        'key'   => 'api.catalog.attribute_groups.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.attribute_groups.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.attribute_groups.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.attribute_groups.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.attribute_groups.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.attribute_groups.patch',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.attribute_groups.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.attribute_groups.delete',
        'sort'  => 3,
    ],

    // ── Families ────────────────────────────────────────────
    [
        'key'    => 'api.catalog.families',
        'module' => 'pim',
        'name'   => 'admin::app.acl.attribute-families',
        'route'  => 'admin.api.families.index',
        'sort'   => 6,
    ], [
        'key'   => 'api.catalog.families.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.families.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.families.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.families.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.families.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.families.patch',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.families.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.families.delete',
        'sort'  => 3,
    ],

    [
        'key'              => 'api.catalog.families.variant_structures',
        'admin_permission' => 'catalog.families.variant-structures',
        'name'             => 'admin::app.acl.variant-structures',
        'route'            => 'admin.api.families-variant-structures.index',
        'sort'             => 4,
    ], [
        'key'   => 'api.catalog.families.variant_structures',
        'name'  => 'admin::app.acl.variant-structures',
        'route' => 'admin.api.families-variant-structures.get',
        'sort'  => 4,
    ], [
        'key'              => 'api.catalog.families.variant_structures.create',
        'admin_permission' => 'catalog.families.variant-structures.create',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.families-variant-structures.store',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.families.variant_structures.edit',
        'admin_permission' => 'catalog.families.variant-structures.edit',
        'name'             => 'admin::app.acl.edit',
        'route'            => 'admin.api.families-variant-structures.update',
        'sort'             => 2,
    ], [
        'key'   => 'api.catalog.families.variant_structures.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.families-variant-structures.patch',
        'sort'  => 2,
    ], [
        'key'              => 'api.catalog.families.variant_structures.delete',
        'admin_permission' => 'catalog.families.variant-structures.delete',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.families-variant-structures.delete',
        'sort'             => 3,
    ],

    [
        'key'              => 'api.catalog.passports',
        'admin_permission' => 'catalog.passport.view',
        'module'           => 'pim',
        'name'             => 'admin::app.acl.passports',
        'route'            => 'admin.api.passports.index',
        'sort'             => 7,
    ], [
        'key'   => 'api.catalog.passports',
        'name'  => 'admin::app.acl.passports',
        'route' => 'admin.api.passports.get',
        'sort'  => 7,
    ], [
        'key'              => 'api.catalog.passports.publish',
        'admin_permission' => 'catalog.passport.publish',
        'name'             => 'admin::app.acl.publish',
        'route'            => 'admin.api.passports.publish',
        'sort'             => 8,
    ], [
        'key'              => 'api.catalog.passports.withdraw',
        'admin_permission' => 'catalog.passport.withdraw',
        'name'             => 'admin::app.acl.withdraw',
        'route'            => 'admin.api.passports.withdraw',
        'sort'             => 9,
    ], [
        'key'   => 'api.catalog.passports.withdraw',
        'name'  => 'admin::app.acl.withdraw',
        'route' => 'admin.api.passports.reinstate',
        'sort'  => 9,
    ], [
        'key'   => 'api.catalog.passports.redact',
        'name'  => 'admin::app.acl.redact',
        'route' => 'admin.api.passports.redact',
        'sort'  => 10,
    ],
];
