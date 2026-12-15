<?php

use App\Http\Controllers\JobTypeController;
use App\Models\JobType;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Support\Facades\Route;

Route::inertia('/login', 'auth/Login', ['appName' => config('app.name')])
    ->middleware('guest')->name('login');

Route::inertia('/', 'Home', ['appName' => config('app.name')])
    ->middleware('auth')->name('home');

Route::middleware('auth')->group(function (): void {
    Route::resource('job-types', JobTypeController::class)
        ->parameters(['job-types' => 'jobType'])
        ->only(['index', 'create', 'store', 'edit', 'update'])
        ->middlewareFor('index', Authorize::using('viewAny', JobType::class))
        ->middlewareFor(['create', 'store'], Authorize::using('create', JobType::class))
        ->middlewareFor(['edit', 'update'], Authorize::using('update', 'jobType'));
    Route::patch('job-types/{jobType}/move', [JobTypeController::class, 'move'])
        ->can('update', 'jobType')->name('job-types.move');
    Route::patch('job-types/{jobType}/archive', [JobTypeController::class, 'archive'])
        ->can('update', 'jobType')->name('job-types.archive');
});
