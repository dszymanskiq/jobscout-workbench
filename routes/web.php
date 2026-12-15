<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JobSiteController;
use App\Http\Controllers\JobTypeController;
use App\Models\JobSource;
use App\Models\JobType;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Support\Facades\Route;

Route::inertia('/login', 'auth/Login', ['appName' => config('app.name')])
    ->middleware('guest')->name('login');

Route::middleware('auth')->group(function (): void {
    Route::get('/', DashboardController::class)
        ->can('viewAny', JobType::class)->name('home');

    Route::resource('job-sites', JobSiteController::class)
        ->parameters(['job-sites' => 'jobSite'])
        ->only(['index', 'create', 'store', 'edit', 'update'])
        ->middlewareFor('index', Authorize::using('viewAny', JobSource::class))
        ->middlewareFor(['create', 'store'], Authorize::using('create', JobSource::class))
        ->middlewareFor(['edit', 'update'], Authorize::using('update', 'jobSite'));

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
