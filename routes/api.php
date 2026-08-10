<?php

use App\Http\Controllers\RosterController;
use App\Http\Controllers\TrialBookingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application.
|
*/

// Trial Booking Endpoints
Route::post('/trial-bookings', [TrialBookingController::class, 'store'])
    ->name('trial-bookings.store');

Route::post('/trial-bookings/{booking}/payment', [TrialBookingController::class, 'processPayment'])
    ->name('trial-bookings.payment');

// Class Roster Endpoint
Route::get('/classes/{class}/roster', [RosterController::class, 'show'])
    ->name('classes.roster');

Route::post('/trial-bookings', [TrialBookingController::class, 'store'])
    ->name('trial-bookings.store');