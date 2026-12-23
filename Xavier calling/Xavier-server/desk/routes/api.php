<?php

use App\Http\Controllers\VoiceModeController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeskApiController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);
Route::get('/avatars/{filename}', [DeskApiController::class, 'serveAvatar']);
Route::post('/voice/log', [VoiceModeController::class, 'log']);

Route::middleware('api.token')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/profile', [DeskApiController::class, 'updateProfile']);
    Route::post('/profile/availability', [DeskApiController::class, 'setAvailability']);
    Route::post('/profile/photo', [DeskApiController::class, 'uploadPhoto']);
    Route::delete('/profile/photo', [DeskApiController::class, 'removePhoto']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/home', [DeskApiController::class, 'home']);
    Route::get('/courses', [DeskApiController::class, 'courses']);
    Route::get('/leads', [DeskApiController::class, 'leads']);
    Route::post('/leads', [DeskApiController::class, 'storeLead']);
    Route::get('/history', [DeskApiController::class, 'history']);
    Route::get('/leads/{id}', [DeskApiController::class, 'showLead']);
    Route::post('/leads/{id}/notes', [DeskApiController::class, 'storeNote']);
    Route::post('/leads/{id}/dial', [DeskApiController::class, 'dial']);
    Route::post('/leads/{id}/ai-call', [DeskApiController::class, 'aiCall']);
    Route::post('/leads/{id}/follow-ups', [DeskApiController::class, 'storeFollowUp']);
    Route::get('/follow-ups', [DeskApiController::class, 'followUps']);
    Route::post('/follow-ups/{id}/done', [DeskApiController::class, 'completeFollowUp']);
    Route::post('/follow-ups/{id}/edit', [DeskApiController::class, 'updateFollowUp']);
    Route::post('/follow-ups/{id}/reschedule', [DeskApiController::class, 'rescheduleFollowUp']);
    Route::post('/follow-ups/{id}/cancel', [DeskApiController::class, 'cancelFollowUp']);
    Route::get('/calls', [DeskApiController::class, 'calls']);
});
