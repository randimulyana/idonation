<?php

use App\Http\Controllers\DonationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DonationController::class, 'index'])->name('donation.index');
Route::get('/donation', [DonationController::class, 'create'])->name('donation.create');
