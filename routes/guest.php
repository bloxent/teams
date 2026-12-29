<?php

use Illuminate\Support\Facades\Route;
use Teams\ClientController;

// /extensions/teams: before the sign-in, for somebody with a key in their hand. Counted for each address.
Route::controller(ClientController::class)->group(function (): void {
    Route::post('/key', 'look')->middleware('throttle:12,1,teams-guest');
    Route::post('/account', 'account')->middleware('throttle:4,60,teams-account');
});
