<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\MockAttemptController;
use App\Http\Controllers\Api\PublicConfigController;
use App\Http\Controllers\Api\PracticeSessionController;
use App\Http\Controllers\Api\StudentApiController;
use App\Http\Controllers\Api\UpgradeAccessController;
use App\Http\Controllers\Api\ViniChatController;
use Illuminate\Support\Facades\Route;

Route::get('/public/platform-config', PublicConfigController::class);
Route::post('/mobile/login', [AuthController::class, 'login']);
Route::post('/mobile/register', [AuthController::class, 'register']);
Route::post('/mobile/register/verify', [AuthController::class, 'verifyRegistration']);
Route::post('/mobile/register/resend', [AuthController::class, 'resendRegistrationOtp']);
Route::post('/mobile/password/forgot', [AuthController::class, 'requestPasswordReset']);
Route::post('/mobile/password/resend', [AuthController::class, 'resendPasswordResetOtp']);
Route::post('/mobile/password/verify', [AuthController::class, 'verifyPasswordResetOtp']);
Route::post('/mobile/password/reset', [AuthController::class, 'resetPasswordWithOtp']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/mobile/logout', [AuthController::class, 'logout']);
    Route::post('/generate-login-token', [UpgradeAccessController::class, 'store']);
    Route::get('/student/bootstrap', [StudentApiController::class, 'bootstrap']);
    Route::get('/user/profile', [StudentApiController::class, 'profile']);
    Route::put('/student/profile', [StudentApiController::class, 'updateProfile']);
    Route::put('/student/password', [StudentApiController::class, 'updatePassword']);
    Route::get('/doubts', [CommunityController::class, 'index']);
    Route::post('/doubt', [CommunityController::class, 'store'])->middleware('throttle:12,1');
    Route::get('/doubt/{doubt}', [CommunityController::class, 'show']);
    Route::put('/doubt/{doubt}', [CommunityController::class, 'updateDoubt']);
    Route::delete('/doubt/{doubt}', [CommunityController::class, 'destroyDoubt']);
    Route::post('/reply', [CommunityController::class, 'reply'])->middleware('throttle:20,1');
    Route::put('/reply/{doubtReply}', [CommunityController::class, 'updateReply']);
    Route::delete('/reply/{doubtReply}', [CommunityController::class, 'destroyReply']);
    Route::post('/upvote', [CommunityController::class, 'upvote']);
    Route::post('/downvote', [CommunityController::class, 'downvote']);
    Route::post('/mark-solved', [CommunityController::class, 'markSolved']);
    Route::post('/report', [CommunityController::class, 'report'])->middleware('throttle:20,1');

    Route::post('/practice-sessions', [PracticeSessionController::class, 'store']);
    Route::get('/practice-sessions/{practiceSession}', [PracticeSessionController::class, 'show']);
    Route::post('/practice-sessions/{practiceSession}/answer', [PracticeSessionController::class, 'answer']);
    Route::post('/practice-sessions/{practiceSession}/complete', [PracticeSessionController::class, 'complete']);

    Route::post('/mock-tests/{mockTest}/start', [MockAttemptController::class, 'store']);
    Route::get('/mock-attempts/{mockAttempt}', [MockAttemptController::class, 'show']);
    Route::post('/mock-attempts/{mockAttempt}/answer', [MockAttemptController::class, 'answer']);
    Route::post('/mock-attempts/{mockAttempt}/pause', [MockAttemptController::class, 'pause']);
    Route::post('/mock-attempts/{mockAttempt}/resume', [MockAttemptController::class, 'resume']);
    Route::post('/mock-attempts/{mockAttempt}/violation', [MockAttemptController::class, 'violation']);
    Route::post('/mock-attempts/{mockAttempt}/submit', [MockAttemptController::class, 'submit']);

    Route::post('/v1/ai/chat', [ViniChatController::class, 'chat']);
});
