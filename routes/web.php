<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'api is working fine',
        'app' => 'Daily Hisab Backend API',
        'version' => '1.0.0',
    ]);
});

