<?php

use Illuminate\Support\Facades\Route;
use Webkul\SmartImport\Http\Controllers\SmartImportController;

Route::group(['middleware' => ['admin'], 'prefix' => config('app.admin_url')], function (): void {
    Route::controller(SmartImportController::class)->prefix('data-transfer/smart-imports')->name('admin.smart_imports.')->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::post('', 'store')->name('store');
        Route::get('{id}', 'show')->name('show')->whereNumber('id');
        Route::get('{id}/status', 'status')->name('status')->whereNumber('id');
        Route::get('{id}/rows', 'rows')->name('rows')->whereNumber('id');
        Route::get('{id}/report', 'report')->name('report')->whereNumber('id');
        Route::get('{id}/file', 'file')->name('file')->whereNumber('id');
        Route::put('{id}/mapping', 'mapping')->name('mapping')->whereNumber('id');
        Route::put('{id}/fixes', 'fixes')->name('fixes')->whereNumber('id');
        Route::put('{id}/scope', 'scope')->name('scope')->whereNumber('id');
        Route::post('{id}/import', 'import')->name('import')->whereNumber('id');
        Route::delete('{id}', 'destroy')->name('delete')->whereNumber('id');
    });
});
