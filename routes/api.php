<?php

use App\Http\Controllers\DonationController;
use Illuminate\Support\Facades\Route;

Route::post('/donation', [DonationController::class, 'store'])
    ->middleware('throttle:10,1');

Route::post('/donation/{donation}/snap-token', [DonationController::class, 'refreshSnapToken'])
    ->middleware('throttle:10,1');

Route::post('/midtrans/notification', [DonationController::class, 'notification']);
