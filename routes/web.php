<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/login', 'auth/Login', ['appName' => config('app.name')])
    ->middleware('guest')->name('login');

Route::inertia('/', 'Home', ['appName' => config('app.name')])
    ->middleware('auth')->name('home');
