<?php

use Illuminate\Support\Facades\Route;
use Webkul\Admin\Http\Controllers\Catalog\AssociationTypeController;
use Webkul\Admin\Http\Controllers\Catalog\AttributeController;
use Webkul\Admin\Http\Controllers\Catalog\AttributeFamilyController;
use Webkul\Admin\Http\Controllers\Catalog\AttributeGroupController;
use Webkul\Admin\Http\Controllers\Catalog\AttributeOptionController;
use Webkul\Admin\Http\Controllers\Catalog\CategoryController;
use Webkul\Admin\Http\Controllers\Catalog\CategoryFieldController;
use Webkul\Admin\Http\Controllers\Catalog\Options\AjaxOptionsController;
use Webkul\Admin\Http\Controllers\Catalog\ProductBulkEditController;
use Webkul\Admin\Http\Controllers\Catalog\ProductController;
use Webkul\Admin\Http\Controllers\Catalog\ProductGridViewController;
use Webkul\Admin\Http\Controllers\Catalog\ProductTemplateController;
use Webkul\Admin\Http\Middleware\EnsureChannelLocaleIsValid;

/**
 * Catalog routes.
 */
Route::group(['middleware' => ['admin'], 'prefix' => config('app.admin_url')], function () {
    Route::prefix('catalog')->group(function () {
        /**
         * Attributes routes.
         */
        Route::controller(AttributeController::class)->prefix('attributes')->group(function () {
            Route::get('', 'index')->name('admin.catalog.attributes.index');

            Route::get('create', 'create')->name('admin.catalog.attributes.create');

            Route::post('create', 'store')->name('admin.catalog.attributes.store');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.attributes.edit');

            Route::put('edit/{id}', 'update')->name('admin.catalog.attributes.update');

            Route::delete('edit/{id}', 'destroy')->name('admin.catalog.attributes.delete');

            Route::post('mass-delete', 'massDestroy')->name('admin.catalog.attributes.mass_delete');
        });

        /**
         * Attribute Options routes.
         */
        Route::controller(AttributeOptionController::class)->prefix('attributes/{attribute_id}/options')->whereNumber(['attribute_id', 'id'])->group(function (): void {
            Route::get('', 'index')->name('admin.catalog.attributes.options.index');

            Route::post('create', 'store')->name('admin.catalog.attributes.options.store');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.attributes.options.edit');

            Route::put('edit/{id}', 'update')->name('admin.catalog.attributes.options.update');

            Route::put('update-sort', 'updateSort')->name('admin.catalog.attributes.options.update_sort');

            Route::delete('delete/{id}', 'destroy')->name('admin.catalog.attributes.options.delete');
        });

        /**
         * Attributes group routes.
         */
        Route::controller(AttributeGroupController::class)->prefix('attribute-groups')->group(function (): void {
            Route::get('', 'index')->name('admin.catalog.attribute.groups.index');

            Route::get('create', 'create')->name('admin.catalog.attribute.groups.create');

            Route::post('create', 'store')->name('admin.catalog.attribute.groups.store');

            Route::post('quick-store', 'quickStore')->name('admin.catalog.attribute.groups.quick-store');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.attribute.groups.edit');

            Route::put('edit/{id}', 'update')->name('admin.catalog.attribute.groups.update');

            Route::delete('edit/{id}', 'destroy')->name('admin.catalog.attribute.groups.delete');
        });

        /**
         * Attribute families routes.
         */
        Route::controller(AttributeFamilyController::class)->prefix('attribute-families')->whereNumber(['groupId', 'structureId'])->group(function (): void {
            Route::get('', 'index')->name('admin.catalog.families.index');

            Route::post('create', 'store')->name('admin.catalog.families.store');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.families.edit');

            Route::get('edit/{id}/groups', 'groups')->name('admin.catalog.families.groups');

            Route::get('edit/{id}/groups/{groupId}/attributes', 'groupAttributes')->name('admin.catalog.families.group-attributes');

            Route::get('edit/{id}/variant-structures', 'variantStructures')->name('admin.catalog.families.variant-structures.index');

            Route::get('edit/{id}/variant-structures/{structureId}/edit', 'editVariantStructure')->name('admin.catalog.families.variant-structures.edit');

            Route::put('edit/{id}/variant-structures', 'saveVariantStructures')->name('admin.catalog.families.variant-structures.save');

            Route::delete('edit/{id}/variant-structures/{structureId}', 'deleteVariantStructure')->name('admin.catalog.families.variant-structures.delete');

            Route::put('edit/{id}', 'update')->name('admin.catalog.families.update');

            Route::delete('edit/{id}', 'destroy')->name('admin.catalog.families.delete');
        });

        /**
         * Categories routes.
         */
        Route::controller(CategoryController::class)->prefix('categories')->group(function () {
            Route::get('', 'index')->name('admin.catalog.categories.index');

            Route::get('create', 'create')->name('admin.catalog.categories.create');

            Route::post('create', 'store')->name('admin.catalog.categories.store');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.categories.edit');

            Route::put('edit/{id}', 'update')->name('admin.catalog.categories.update');

            Route::delete('edit/{id}', 'destroy')->name('admin.catalog.categories.delete');

            Route::post('mass-delete', 'massDestroy')->name('admin.catalog.categories.mass_delete');

            Route::get('search', 'search')->name('admin.catalog.categories.search');

            Route::post('tree', 'tree')->name('admin.catalog.categories.tree');

            Route::get('children-tree', 'children')->name('admin.catalog.categories.children.tree');

            Route::get('descendants', 'descendants')->name('admin.catalog.categories.descendants');
        });

        /**
         * Categories routes.
         */
        Route::controller(CategoryFieldController::class)->prefix('category-fields')->whereNumber('id')->group(function (): void {
            Route::get('', 'index')->name('admin.catalog.category_fields.index');

            Route::get('create', 'create')->name('admin.catalog.category_fields.create');

            Route::post('create', 'store')->name('admin.catalog.category_fields.store');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.category_fields.edit');

            Route::put('edit/{id}', 'update')->name('admin.catalog.category_fields.update');

            Route::delete('edit/{id}', 'destroy')->name('admin.catalog.category_fields.delete');

            Route::post('mass-delete', 'massDestroy')->name('admin.catalog.category_fields.mass_delete');

            Route::post('mass-update', 'massUpdate')->name('admin.catalog.category_fields.mass_update');

            Route::get('{id}/options', 'getCategoryFieldOptions')->name('admin.catalog.category_fields.options');
        });

        /**
         * Association types routes.
         */
        Route::controller(AssociationTypeController::class)->prefix('association-types')->group(function () {
            Route::get('', 'index')->name('admin.catalog.association_types.index');

            Route::get('search', 'search')->name('admin.catalog.association_types.search');

            Route::post('create', 'store')->name('admin.catalog.association_types.store');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.association_types.edit');

            Route::put('edit/{id}', 'update')->name('admin.catalog.association_types.update');

            Route::delete('{id}', 'destroy')->name('admin.catalog.association_types.delete');

            Route::post('mass-delete', 'massDestroy')->name('admin.catalog.association_types.mass_delete');

            Route::post('mass-update', 'massUpdate')->name('admin.catalog.association_types.mass_update');
        });

        Route::controller(AjaxOptionsController::class)->prefix('ajax-options')->group(function () {
            Route::get('fetch-options', 'getOptions')->name('admin.catalog.options.fetch-all');
        });

        /**
         * Sync route.
         */
        Route::get('/sync', [ProductController::class, 'sync'])->name('admin.catalog.products.sync');

        /**
         * Products routes.
         */
        Route::controller(ProductController::class)->prefix('products')->group(function () {
            Route::get('', 'index')->name('admin.catalog.products.index');

            Route::match(['get', 'post'], 'quick-export', 'quickExport')->name('admin.catalog.products.quick-export');

            Route::post('quick-export/queue', 'queueQuickExport')->name('admin.catalog.products.quick-export.queue');

            Route::get('quick-export/download/{file}', 'downloadQuickExport')
                ->where('file', '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\\.(csv|xls|xlsx)')
                ->name('admin.catalog.products.quick-export.download');

            Route::post('create', 'store')->name('admin.catalog.products.store');

            Route::post('copy/{id}', 'copy')->name('admin.catalog.products.copy');

            Route::post('{configurableId}/variant-node', 'createVariantNode')->name('admin.catalog.products.variant_node.create');

            Route::get('{configurableId}/variant-children', 'variantChildren')->name('admin.catalog.products.variant_children');

            Route::match(['get', 'post'], '{id}/variants', 'configurableVariants')->name('admin.catalog.products.configurable_variants');

            Route::get('edit/{id}/completeness', 'completeness')->name('admin.catalog.products.completeness');

            Route::get('edit/{id}/attribute-groups', 'attributeGroups')->name('admin.catalog.products.attribute_groups');

            Route::get('edit/{id}/attribute-groups/{groupId}/fields', 'attributeGroupFields')->name('admin.catalog.products.attribute_group_fields');

            Route::get('edit/{id}', 'edit')->name('admin.catalog.products.edit')->middleware(EnsureChannelLocaleIsValid::class);

            Route::put('edit/{id}', 'update')->name('admin.catalog.products.update');

            Route::delete('edit/{id}', 'destroy')->name('admin.catalog.products.delete');

            Route::post('mass-update', 'massUpdate')->name('admin.catalog.products.mass_update');

            Route::post('mass-delete', 'massDestroy')->name('admin.catalog.products.mass_delete');

            Route::get('search', 'search')->name('admin.catalog.products.search');

            Route::get('filterable-attributes', 'filterableAttributes')->name('admin.catalog.products.filterable_attributes');

            Route::post('check-variant', 'checkVariantUniqueness')->name('admin.catalog.products.check-variant');

            Route::get('get/locale', 'getLocale')->name('admin.catalog.product.get_locale');

            Route::get('get/attributes', 'getAttribute')->name('admin.catalog.product.get_attribute');
        });

        Route::controller(ProductTemplateController::class)->prefix('products/edit/{id}/templates')->group(function () {
            Route::get('suggestions', 'suggestions')->name('admin.catalog.products.template_suggestions');

            Route::post('preview', 'preview')->name('admin.catalog.products.template_preview');
        });

        Route::controller(ProductGridViewController::class)->prefix('products/grid-views')->group(function () {
            Route::get('', 'index')->name('admin.catalog.products.grid_views.index');

            Route::post('', 'store')->name('admin.catalog.products.grid_views.store');

            Route::delete('{id}', 'destroy')->name('admin.catalog.products.grid_views.delete');
        });

        Route::controller(ProductBulkEditController::class)->prefix('products/bulkedit')->group(function () {
            Route::get('', 'index')->name('admin.catalog.products.bulkedit');

            Route::get('fetch-attributes', 'getAttributes')->name('admin.catalog.bulkedit.attributes.fetch-all');

            Route::post('filters', 'filters')->name('admin.catalog.products.bulkedit.filters');

            Route::post('save', 'handleBulkSave')->name('admin.catalog.products.bulk-edit.save');

            Route::post('save-media', 'storeProductMedia')->name('admin.catalog.products.bulk-edit.save-media');
        });
    });
});
