<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => config('app.name', 'PayHub API'),
    'version' => 'v1',
    'documentation' => url('/api/documentation'),
    'health' => url('/up'),
]));
