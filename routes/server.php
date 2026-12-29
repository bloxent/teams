<?php

use Illuminate\Support\Facades\Route;
use Teams\ServerController;

// /api/client/servers/{server}/extensions/teams
Route::get('/', [ServerController::class, 'show']);
