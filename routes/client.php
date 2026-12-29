<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use Teams\ClientController;

// /api/client/extensions/teams: whoever is signed in. Who gets which rights is decided in the panel: a key for programs may look and no more.
Route::controller(ClientController::class)->whereNumber(['id', 'person', 'team', 'group'])->group(function (): void {
    Route::get('/', 'show');
    Route::get('/mine', 'mine');
    Route::get('/log', 'log');
    Route::get('/servers', 'servers');
    Route::get('/folders', 'folders');
    Route::middleware(RequireSessionAuthentication::class)->group(function (): void {
        Route::post('/groups', 'group');
        Route::put('/groups/{id}', 'group');
        Route::delete('/groups/{id}', 'dropGroup');
        Route::post('/teams', 'team');
        Route::put('/teams/{id}', 'team');
        Route::delete('/teams/{id}', 'dropTeam');
        Route::post('/people', 'alone')->middleware('throttle:30,1,teams-people');
        Route::post('/teams/{id}/people', 'join')->middleware('throttle:30,1,teams-people');
        Route::put('/teams/{id}/people/{person}', 'member');
        Route::delete('/teams/{id}/people/{person}', 'leave');
        Route::put('/lines/{team}/{group}', 'line');
        Route::delete('/lines/{team}/{group}', 'cut');
        Route::post('/keys', 'key')->middleware('throttle:20,1,teams-make');
        Route::put('/keys/{id}', 'extend');
        Route::post('/keys/{id}/link', 'again')->middleware('throttle:20,1,teams-make');
        Route::delete('/keys/{id}', 'endKey');
        Route::delete('/keys/{id}/guests/{person}', 'dropGuest');
        Route::post('/again', 'giveAgain');
        // Somebody with a key. Few tries, so that nobody asks for one after the other.
        Route::post('/key', 'look')->middleware('throttle:12,1,teams-key');
        Route::post('/key/enter', 'enter')->middleware('throttle:12,1,teams-key');
    });
});
