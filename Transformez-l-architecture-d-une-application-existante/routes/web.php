<?php

use Illuminate\Support\Facades\Route;

Route::view('reset-password/{token}', 'app', ['basePath' => '/'])->name('password.reset');

Route::view('{path?}', 'app', ['basePath' => '/'])
    ->where('path', '(?!api/|docs|up$).*')
    ->name('home');
