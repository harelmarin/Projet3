<?php

use Illuminate\Support\Facades\Route;

Route::view('{path?}', 'app', ['basePath' => '/'])
    ->where('path', '(?!api/|docs|up$).*')
    ->name('home');
