<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use Teams\AdminController;

// /api/admin/extensions/teams: administrators only, the panel sees to it.
Route::controller(AdminController::class)->group(function (): void {
    Route::get('/', 'show');
    Route::get('/log', 'log');
    Route::get('/person', 'person');
    Route::middleware(RequireSessionAuthentication::class)->group(function (): void {
        Route::put('/owners/{id}', 'stop')->whereNumber('id');
        Route::post('/again', 'again');
        Route::put('/options', 'options');
    });
});
