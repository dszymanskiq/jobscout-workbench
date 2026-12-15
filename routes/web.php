<?php

use App\Http\Controllers\JobTypeController;
use Illuminate\Support\Facades\Route;

Route::inertia('/login', 'auth/Login', ['appName' => config('app.name')])
    ->middleware('guest')->name('login');

Route::inertia('/', 'Home', ['appName' => config('app.name')])
    ->middleware('auth')->name('home');

Route::middleware('auth')->group(function (): void {
    Route::resource('job-types', JobTypeController::class)
        ->parameters(['job-types' => 'jobType'])->only(['index', 'create', 'store', 'edit', 'update']);
    Route::patch('job-types/{jobType}/move', [JobTypeController::class, 'move'])->name('job-types.move');
    Route::patch('job-types/{jobType}/archive', [JobTypeController::class, 'archive'])->name('job-types.archive');
});
