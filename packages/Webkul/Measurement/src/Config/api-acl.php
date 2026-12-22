<?php

return [
    [
        'key'              => 'api.catalog.measurements',
        'admin_permission' => 'catalog.measurements.families',
        'name'             => 'measurement::app.acl.measurements',
        'route'            => 'admin.api.measurement.index',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.measurements',
        'admin_permission' => 'catalog.measurements.families',
        'name'             => 'measurement::app.acl.measurements',
        'route'            => 'admin.api.measurement.show',
        'sort'             => 1,
    ], [
        'key'   => 'api.catalog.measurements.units',
        'name'  => 'measurement::app.acl.units',
        'route' => 'admin.api.measurement-units.index',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.measurements.units',
        'name'  => 'measurement::app.acl.units',
        'route' => 'admin.api.measurement-units.show',
        'sort'  => 2,
    ], [
        'key'              => 'api.catalog.measurements',
        'admin_permission' => 'catalog.attributes.edit',
        'name'             => 'measurement::app.acl.measurements',
        'route'            => 'admin.api.attribute-measurement.show',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.measurements',
        'admin_permission' => 'catalog.attributes.edit',
        'name'             => 'measurement::app.acl.measurements',
        'route'            => 'admin.api.attribute-measurement.getUnitsByFamily',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.measurements.create',
        'admin_permission' => 'catalog.measurements.families.create',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.measurement.store',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.measurements.create',
        'admin_permission' => 'catalog.measurements.units.create',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.measurement.store',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.measurements.edit',
        'admin_permission' => 'catalog.measurements.families.edit',
        'name'             => 'admin::app.acl.edit',
        'route'            => 'admin.api.measurement.update',
        'sort'             => 2,
    ], [
        'key'              => 'api.catalog.measurements.edit',
        'admin_permission' => 'catalog.measurements.units.create',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.measurement.update',
        'sort'             => 2,
    ], [
        'key'              => 'api.catalog.measurements.edit',
        'admin_permission' => 'catalog.measurements.units.edit',
        'name'             => 'admin::app.acl.edit',
        'route'            => 'admin.api.measurement.update',
        'sort'             => 2,
    ], [
        'key'              => 'api.catalog.measurements.edit',
        'admin_permission' => 'catalog.measurements.units.delete',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.measurement.update',
        'sort'             => 2,
    ], [
        'key'              => 'api.catalog.measurements.delete',
        'admin_permission' => 'catalog.measurements.families.delete',
        'name'             => 'admin::app.acl.delete',
        'route'            => 'admin.api.measurement.delete',
        'sort'             => 3,
    ],

    [
        'key'   => 'api.catalog.measurements.units.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.api.measurement-units.store',
        'sort'  => 1,
    ], [
        'key'   => 'api.catalog.measurements.units.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.api.measurement-units.update',
        'sort'  => 2,
    ], [
        'key'   => 'api.catalog.measurements.units.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.api.measurement-units.delete',
        'sort'  => 3,
    ],

    [
        'key'              => 'api.catalog.measurements.create',
        'admin_permission' => 'catalog.attributes.edit',
        'name'             => 'admin::app.acl.create',
        'route'            => 'admin.api.attribute-measurement.store',
        'sort'             => 1,
    ], [
        'key'              => 'api.catalog.measurements.edit',
        'admin_permission' => 'catalog.attributes.edit',
        'name'             => 'admin::app.acl.edit',
        'route'            => 'admin.api.attribute-measurement.update',
        'sort'             => 2,
    ],
];
