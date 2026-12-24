<?php

use App\Http\Controllers\Api\RatesController;
use Illuminate\Support\Facades\Route;

/*
| Public, read-only JSON for the LAX Jewellers Chrome extension (served under /api, no sessions or cookies).
| Only GET routes that return public rate information belong here.
*/
Route::get('/v1/rates', RatesController::class)->middleware('throttle:60,1')->name('api.rates');
