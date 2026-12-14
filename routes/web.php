<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ClassificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentTypeController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OrgUnitController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/locale/{locale}', LocaleController::class)->name('locale');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // M1 Organisation
    Route::middleware('can:org.manage')->group(function () {
        Route::resource('org-units', OrgUnitController::class)->except(['show', 'destroy']);
    });
    Route::middleware('can:users.manage')->group(function () {
        Route::get('users/import', [UserController::class, 'importForm'])->name('users.import');
        Route::post('users/import', [UserController::class, 'import'])->name('users.import.store');
        Route::get('users/template.csv', [UserController::class, 'template'])->name('users.template');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
    });

    // M2 Classification scheme
    Route::get('classification', [ClassificationController::class, 'index'])->name('classification.index');
    Route::get('classification/export.csv', [ClassificationController::class, 'export'])->name('classification.export');
    Route::middleware('can:classification.manage')->group(function () {
        Route::get('classification/create', [ClassificationController::class, 'create'])->name('classification.create');
        Route::post('classification', [ClassificationController::class, 'store'])->name('classification.store');
        Route::get('classification/{node}/edit', [ClassificationController::class, 'edit'])->name('classification.edit');
        Route::put('classification/{node}', [ClassificationController::class, 'update'])->name('classification.update');
        Route::post('classification/{node}/close', [ClassificationController::class, 'close'])->name('classification.close');
        Route::post('classification/{node}/reopen', [ClassificationController::class, 'reopen'])->name('classification.reopen');
    });
    Route::get('classification/{node}', [ClassificationController::class, 'show'])->name('classification.show');

    // Folders (aggregations)
    Route::get('folders', [FolderController::class, 'index'])->name('folders.index');
    Route::get('folders/create', [FolderController::class, 'create'])->name('folders.create')->middleware('can:folders.create');
    Route::post('folders', [FolderController::class, 'store'])->name('folders.store')->middleware('can:folders.create');
    Route::get('folders/{folder}', [FolderController::class, 'show'])->name('folders.show');
    Route::post('folders/{folder}/close', [FolderController::class, 'close'])->name('folders.close');

    // M4 Capture and declaration
    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::get('documents/create', [DocumentController::class, 'create'])->name('documents.create')->middleware('can:documents.create');
    Route::post('documents', [DocumentController::class, 'store'])->name('documents.store')->middleware('can:documents.create');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('documents/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
    Route::put('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    Route::post('documents/{document}/versions', [DocumentController::class, 'addVersion'])->name('documents.versions.store');
    Route::post('documents/{document}/declare', [DocumentController::class, 'declare'])->name('documents.declare');
    Route::get('documents/{document}/versions/{version}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::post('documents/{document}/fixity', [DocumentController::class, 'fixity'])->name('documents.fixity');

    // M9 Audit trail
    Route::middleware('can:audit.view')->group(function () {
        Route::get('audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('audit/export.csv', [AuditController::class, 'export'])->name('audit.export');
        Route::post('audit/verify', [AuditController::class, 'verify'])->name('audit.verify')->middleware('can:audit.verify');
    });
    Route::get('my-activity', [AuditController::class, 'mine'])->name('audit.mine');

    // M12 Administration
    Route::middleware('can:doctypes.manage')->group(function () {
        Route::resource('document-types', DocumentTypeController::class)->except(['show', 'destroy']);
    });
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
