<?php

use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ClassificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispositionController;
use App\Http\Controllers\LegalHoldController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\WorkflowController;
use App\Http\Controllers\RetentionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentTypeController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OrgUnitController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/locale/{locale}', LocaleController::class)->name('locale');
Route::view('/about', 'about')->name('about');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    // Each user may hide or show the § explanations for himself or herself, for the session.
    Route::post('/teaching-mode', function (\Illuminate\Http\Request $request) {
        $request->session()->put('hide_norms', ! $request->session()->get('hide_norms', false));

        return back();
    })->name('teaching-mode');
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
        Route::get('classification/levels', [ClassificationController::class, 'levels'])->name('classification.levels');
        Route::put('classification/levels', [ClassificationController::class, 'updateLevels'])->name('classification.levels.update');
        Route::post('classification/import', [ClassificationController::class, 'import'])->name('classification.import');
        Route::post('classification/import-nraa', [RetentionController::class, 'importNraa'])->name('classification.import-nraa');
        Route::post('classification', [ClassificationController::class, 'store'])->name('classification.store');
        Route::get('classification/{node}/edit', [ClassificationController::class, 'edit'])->name('classification.edit');
        Route::put('classification/{node}', [ClassificationController::class, 'update'])->name('classification.update');
        Route::post('classification/{node}/close', [ClassificationController::class, 'close'])->name('classification.close');
        Route::post('classification/{node}/reopen', [ClassificationController::class, 'reopen'])->name('classification.reopen');
    });
    Route::get('classification/{node}', [ClassificationController::class, 'show'])->name('classification.show');

    // M5 Mail register
    Route::get('mail', [MailController::class, 'index'])->name('mail.index');
    Route::get('mail/create', [MailController::class, 'create'])->name('mail.create');
    Route::post('mail', [MailController::class, 'store'])->name('mail.store');
    Route::get('mail/register', [MailController::class, 'register'])->name('mail.register');
    Route::get('mail/{mail}', [MailController::class, 'show'])->name('mail.show');
    Route::get('mail/{mail}/attachment', [MailController::class, 'attachment'])->name('mail.attachment');
    Route::get('mail/{mail}/view', [MailController::class, 'view'])->name('mail.view');
    Route::post('mail/{mail}/route', [MailController::class, 'route'])->name('mail.route');
    Route::post('mail/{mail}/take', [MailController::class, 'take'])->name('mail.take');
    Route::post('mail/{mail}/file', [MailController::class, 'file'])->name('mail.file');
    Route::post('mail/{mail}/close', [MailController::class, 'close'])->name('mail.close');
    Route::post('mail/{mail}/dispatch', [MailController::class, 'dispatch'])->name('mail.dispatch');

    // M6 Workflows
    Route::get('tasks', [WorkflowController::class, 'tasks'])->name('workflow.tasks');
    Route::post('documents/{document}/workflow', [WorkflowController::class, 'start'])->name('workflow.start');
    Route::post('workflow-tasks/{task}/decide', [WorkflowController::class, 'decide'])->name('workflow.decide');
    Route::post('workflows/{instance}/cancel', [WorkflowController::class, 'cancel'])->name('workflow.cancel');
    Route::middleware('can:workflow.manage')->group(function () {
        Route::get('circuits', [WorkflowController::class, 'templates'])->name('workflow.templates');
        Route::get('circuits/create', [WorkflowController::class, 'edit'])->name('workflow.templates.create');
        Route::post('circuits', [WorkflowController::class, 'save'])->name('workflow.templates.store');
        Route::get('circuits/{template}/edit', [WorkflowController::class, 'edit'])->name('workflow.templates.edit');
        Route::put('circuits/{template}', [WorkflowController::class, 'save'])->name('workflow.templates.update');
    });

    // M3 Retention schedule, legal holds and disposition
    Route::get('retention', [RetentionController::class, 'index'])->name('retention.index');
    Route::get('retention/export.csv', [RetentionController::class, 'export'])->name('retention.export');
    Route::middleware('can:retention.manage')->group(function () {
        Route::get('retention/{node}/edit', [RetentionController::class, 'edit'])->name('retention.edit');
        Route::put('retention/{node}', [RetentionController::class, 'update'])->name('retention.update');
        Route::delete('retention/{node}', [RetentionController::class, 'destroy'])->name('retention.destroy');
    });
    Route::middleware('can:disposition.view')->group(function () {
        Route::get('holds', [LegalHoldController::class, 'index'])->name('holds.index');
        Route::get('holds/create', [LegalHoldController::class, 'create'])->name('holds.create')->middleware('can:holds.manage');
        Route::post('holds', [LegalHoldController::class, 'store'])->name('holds.store')->middleware('can:holds.manage');
        Route::get('holds/{hold}', [LegalHoldController::class, 'show'])->name('holds.show');
        Route::post('holds/{hold}/folders', [LegalHoldController::class, 'addFolders'])->name('holds.folders')->middleware('can:holds.manage');
        Route::post('holds/{hold}/release', [LegalHoldController::class, 'release'])->name('holds.release')->middleware('can:holds.manage');

        Route::get('disposition', [DispositionController::class, 'index'])->name('disposition.index');
        Route::get('disposition/{batch}', [DispositionController::class, 'show'])->name('disposition.show');
        Route::get('disposition/{batch}/certificate', [DispositionController::class, 'certificate'])->name('disposition.certificate');
        Route::get('disposition/{batch}/package', [DispositionController::class, 'package'])->name('disposition.package')->middleware('can:disposition.execute');
        Route::middleware('can:disposition.propose')->group(function () {
            Route::post('disposition', [DispositionController::class, 'store'])->name('disposition.store');
            Route::post('disposition/{batch}/folders', [DispositionController::class, 'addFolders'])->name('disposition.folders');
            Route::delete('disposition/{batch}/items/{item}', [DispositionController::class, 'removeItem'])->name('disposition.items.destroy');
            Route::post('disposition/{batch}/submit', [DispositionController::class, 'submit'])->name('disposition.submit');
            Route::post('disposition/{batch}/cancel', [DispositionController::class, 'cancel'])->name('disposition.cancel');
        });
        Route::post('disposition/{batch}/approve', [DispositionController::class, 'approve'])->name('disposition.approve')->middleware('can:disposition.approve');
        Route::post('disposition/{batch}/reject', [DispositionController::class, 'reject'])->name('disposition.reject')->middleware('can:disposition.approve');
        Route::post('disposition/{batch}/execute', [DispositionController::class, 'execute'])->name('disposition.execute')->middleware('can:disposition.execute');
    });

    // Folders (aggregations)
    Route::get('folders', [FolderController::class, 'index'])->name('folders.index');
    Route::get('folders/create', [FolderController::class, 'create'])->name('folders.create')->middleware('can:folders.create');
    Route::post('folders', [FolderController::class, 'store'])->name('folders.store')->middleware('can:folders.create');
    Route::post('folders/semi-active', [FolderController::class, 'semiActive'])->name('folders.semi-active');
    Route::get('folders/semi-active/{reference}', [FolderController::class, 'semiActiveSlip'])->name('folders.semi-active.slip');
    Route::get('folders/{folder}', [FolderController::class, 'show'])->name('folders.show');
    Route::post('folders/{folder}/close', [FolderController::class, 'close'])->name('folders.close');
    Route::post('folders/{folder}/event', [FolderController::class, 'event'])->name('folders.event');

    // M4 Capture and declaration
    // M13 Classification assistant
    Route::middleware('can:assistant.use')->group(function () {
        Route::get('assistant', [AssistantController::class, 'index'])->name('assistant.index');
        Route::post('assistant', [AssistantController::class, 'store'])->name('assistant.store')->middleware('throttle:30,1');
        Route::get('assistant/export.csv', [AssistantController::class, 'export'])->name('assistant.export')->middleware('can:assistant.supervise');
        Route::get('assistant/{decision}', [AssistantController::class, 'show'])->name('assistant.show');
        Route::post('assistant/{decision}/decide', [AssistantController::class, 'decide'])->name('assistant.decide');
    });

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
    Route::get('documents/{document}/versions/{version}/view', [DocumentController::class, 'view'])->name('documents.view');
    Route::post('documents/{document}/convert', [DocumentController::class, 'convert'])->name('documents.convert');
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
