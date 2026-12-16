<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// This app is an API; the Angular frontend is served separately.
Route::get('/', static fn () => response()->json(['name' => 'Induction Records API', 'api' => '/api/v1']));
