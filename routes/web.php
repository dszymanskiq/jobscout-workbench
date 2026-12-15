<?php

use App\Http\Controllers\CoverLetterTemplateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JobSourceController;
use App\Http\Controllers\JobTypeController;
use App\Http\Controllers\SearchSettingsController;
use App\Models\JobSource;
use App\Models\JobType;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Support\Facades\Route;

Route::inertia('/login', 'auth/Login')
    ->middleware('guest')->name('login');

Route::middleware('auth')->group(function (): void {
    Route::get('/', DashboardController::class)
        ->can('viewAny', JobType::class)->name('home');

    Route::get('/settings', [SearchSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SearchSettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/cover-letter-template', [CoverLetterTemplateController::class, 'store'])
        ->name('settings.template.store');
    Route::get('/settings/cover-letter-template/preview', [CoverLetterTemplateController::class, 'preview'])
        ->name('settings.template.preview');

    Route::resource('job-sources', JobSourceController::class)
        ->parameters(['job-sources' => 'jobSource'])
        ->only(['index', 'create', 'store', 'edit', 'update'])
        ->middlewareFor('index', Authorize::using('viewAny', JobSource::class))
        ->middlewareFor(['create', 'store'], Authorize::using('create', JobSource::class))
        ->middlewareFor(['edit', 'update'], Authorize::using('update', 'jobSource'));

    Route::resource('job-types', JobTypeController::class)
        ->parameters(['job-types' => 'jobType'])
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
        ->middlewareFor('index', Authorize::using('viewAny', JobType::class))
        ->middlewareFor(['create', 'store'], Authorize::using('create', JobType::class))
        ->middlewareFor(['edit', 'update'], Authorize::using('update', 'jobType'))
        ->middlewareFor('destroy', Authorize::using('delete', 'jobType'));
    Route::patch('job-types/{jobType}/move', [JobTypeController::class, 'move'])
        ->can('update', 'jobType')->name('job-types.move');
    Route::patch('job-types/{jobType}/restore', [JobTypeController::class, 'restore'])
        ->withTrashed()->can('restore', 'jobType')->name('job-types.restore');
});
