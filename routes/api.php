<?php

use App\Http\Controllers\Api\AiMockController;
use App\Http\Controllers\Api\AlternativeBillingController;
use App\Http\Controllers\Api\AppNotificationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommunityController;
use App\Http\Controllers\Api\GooglePlayBillingController;
use App\Http\Controllers\Api\GooglePlayRtdnController;
use App\Http\Controllers\Api\JobAlertDeviceController as ApiJobAlertDeviceController;
use App\Http\Controllers\Api\MobileRuntimeErrorReportController;
use App\Http\Controllers\Api\MockAttemptController;
use App\Http\Controllers\Api\PracticeSessionController;
use App\Http\Controllers\Api\PublicConfigController;
use App\Http\Controllers\Api\StudentApiController;
use App\Http\Controllers\Api\StudentPlanHistoryController;
use App\Http\Controllers\Api\TaxonomyQuestionReportController;
use App\Http\Controllers\Api\UpgradeAccessController;
use App\Http\Controllers\Api\ViniResponseReportController;
use App\Http\Controllers\ViniChatController;
use App\Http\Controllers\ViniChatStatusController;
use App\Http\Controllers\ViniChatSyncController;
use Illuminate\Support\Facades\Route;

Route::get('/public/platform-config', PublicConfigController::class);
Route::post('/google-play/rtdn', GooglePlayRtdnController::class)
    ->middleware('throttle:120,1')
    ->name('google-play.rtdn');
Route::get('/jobs/alerts/options', [ApiJobAlertDeviceController::class, 'options'])->middleware('throttle:jobs-alerts-api-read');
Route::post('/jobs/alerts/devices/register', [ApiJobAlertDeviceController::class, 'register'])->middleware('throttle:jobs-alerts-api-write');
Route::get('/jobs/alerts/devices/{publicId}', [ApiJobAlertDeviceController::class, 'show'])->middleware('throttle:jobs-alerts-api-read');
Route::put('/jobs/alerts/devices/{publicId}/preferences', [ApiJobAlertDeviceController::class, 'updatePreferences'])->middleware('throttle:jobs-alerts-api-write');
Route::post('/jobs/alerts/devices/{publicId}/pause', [ApiJobAlertDeviceController::class, 'pause'])->middleware('throttle:jobs-alerts-api-write');
Route::post('/jobs/alerts/devices/{publicId}/resume', [ApiJobAlertDeviceController::class, 'resume'])->middleware('throttle:jobs-alerts-api-write');
Route::delete('/jobs/alerts/devices/{publicId}', [ApiJobAlertDeviceController::class, 'destroy'])->middleware('throttle:jobs-alerts-api-write');
Route::post('/mobile/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::post('/mobile/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/mobile/register/verify', [AuthController::class, 'verifyRegistration'])->middleware('throttle:10,1');
Route::post('/mobile/register/resend', [AuthController::class, 'resendRegistrationOtp'])->middleware('throttle:6,1');
Route::post('/v2/mobile/register', [AuthController::class, 'registerV2'])->middleware('throttle:5,1');
Route::get('/v2/mobile/register/{token}/delivery-status', [AuthController::class, 'registrationDeliveryStatus'])->middleware('throttle:60,1');
Route::post('/v2/mobile/register/verify', [AuthController::class, 'verifyRegistration'])->middleware('throttle:10,1');
Route::post('/v2/mobile/register/resend', [AuthController::class, 'resendRegistrationOtpV2'])->middleware('throttle:6,1');
Route::post('/mobile/password/forgot', [AuthController::class, 'requestPasswordReset'])->middleware('throttle:5,1');
Route::post('/mobile/password/resend', [AuthController::class, 'resendPasswordResetOtp'])->middleware('throttle:6,1');
Route::post('/mobile/password/verify', [AuthController::class, 'verifyPasswordResetOtp'])->middleware('throttle:10,1');
Route::post('/mobile/password/reset', [AuthController::class, 'resetPasswordWithOtp'])->middleware('throttle:6,1');
Route::post('/mobile/runtime-errors', [MobileRuntimeErrorReportController::class, 'store'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum', 'touch-last-seen', 'single.student.session'])->group(function () {
    Route::post('/mobile/logout', [AuthController::class, 'logout']);
    Route::get('/mobile/google-play/catalog', [GooglePlayBillingController::class, 'catalog']);
    Route::post('/mobile/google-play/verify', [GooglePlayBillingController::class, 'verify'])->middleware('throttle:12,1');
    Route::post('/mobile/google-play/finalize', [GooglePlayBillingController::class, 'finalize'])->middleware('throttle:20,1');
    Route::post('/mobile/google-play/sync', [GooglePlayBillingController::class, 'sync'])->middleware('throttle:12,1');
    Route::post('/mobile/alternative-billing/intents', [AlternativeBillingController::class, 'store'])->middleware('throttle:8,1');
    Route::get('/mobile/alternative-billing/orders/{publicId}/status', [AlternativeBillingController::class, 'status'])->middleware('throttle:20,1');
    Route::post('/play-billing/verify', [GooglePlayBillingController::class, 'verify'])->middleware('throttle:12,1');
    Route::post('/play-billing/finalize', [GooglePlayBillingController::class, 'finalize'])->middleware('throttle:20,1');
    Route::post('/play-billing/sync', [GooglePlayBillingController::class, 'sync'])->middleware('throttle:12,1');
    Route::post('/generate-login-token', [UpgradeAccessController::class, 'store']);
    Route::get('/student/bootstrap', [StudentApiController::class, 'bootstrap']);
    Route::get('/v2/student/bootstrap-shell', [StudentApiController::class, 'bootstrapShell']);
    Route::get('/v2/student/home-summary', [StudentApiController::class, 'homeSummary']);
    Route::get('/v2/student/catalog', [StudentApiController::class, 'catalog']);
    Route::get('/v2/student/mock-center', [StudentApiController::class, 'mockCenter']);
    Route::get('/v2/student/pricing', [StudentApiController::class, 'pricing']);
    Route::get('/user/profile', [StudentApiController::class, 'profile']);
    Route::get('/student/plan-history', [StudentPlanHistoryController::class, 'index']);
    Route::put('/student/profile', [StudentApiController::class, 'updateProfile']);
    Route::post('/student/profile/verify', [StudentApiController::class, 'verifyProfileUpdate']);
    Route::post('/student/profile/resend', [StudentApiController::class, 'resendProfileUpdateOtp'])->middleware('throttle:6,1');
    Route::delete('/student/profile', [StudentApiController::class, 'destroyProfile'])->middleware('throttle:2,1');
    Route::post('/student/profile/delete-request/withdraw', [StudentApiController::class, 'withdrawDeletionRequest'])->middleware('throttle:6,1');
    Route::put('/student/password', [StudentApiController::class, 'updatePassword']);
    Route::get('/doubts', [CommunityController::class, 'index']);
    Route::post('/community/terms/accept', [CommunityController::class, 'acceptTerms'])->middleware('throttle:6,1');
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
    Route::get('/community/blocks', [CommunityController::class, 'blockedUsers']);
    Route::post('/community/users/{user}/block', [CommunityController::class, 'blockUser'])->middleware('throttle:10,1');
    Route::delete('/community/users/{user}/block', [CommunityController::class, 'unblockUser'])->middleware('throttle:10,1');

    Route::post('/practice-sessions', [PracticeSessionController::class, 'store']);
    Route::get('/practice-sessions/{practiceSession}', [PracticeSessionController::class, 'show']);
    Route::post('/practice-sessions/{practiceSession}/answer', [PracticeSessionController::class, 'answer']);
    Route::post('/practice-sessions/{practiceSession}/complete', [PracticeSessionController::class, 'complete']);
    Route::post('/practice-sessions/{practiceSession}/report-question', [TaxonomyQuestionReportController::class, 'storeFromPractice'])->middleware('throttle:15,1');

    Route::prefix('v2')->group(function () {
        Route::post('/practice-sessions', [PracticeSessionController::class, 'store']);
        Route::get('/practice-sessions/{practiceSession}', [PracticeSessionController::class, 'show']);
        Route::post('/practice-sessions/{practiceSession}/answer', [PracticeSessionController::class, 'answerV2']);
        Route::post('/practice-sessions/{practiceSession}/complete', [PracticeSessionController::class, 'complete']);
        Route::post('/mock-tests/{mockTest}/start', [MockAttemptController::class, 'store']);
        Route::get('/mock-attempts/{mockAttempt}', [MockAttemptController::class, 'show']);
        Route::post('/mock-attempts/{mockAttempt}/answer', [MockAttemptController::class, 'answerV2']);
        Route::post('/mock-attempts/{mockAttempt}/submit', [MockAttemptController::class, 'submit']);
    });

    Route::post('/mock-tests/{mockTest}/start', [MockAttemptController::class, 'store']);
    Route::post('/student/ai-mocks/generate', [AiMockController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/mock-attempts/{mockAttempt}', [MockAttemptController::class, 'show']);
    Route::post('/mock-attempts/{mockAttempt}/answer', [MockAttemptController::class, 'answer']);
    Route::post('/mock-attempts/{mockAttempt}/pause', [MockAttemptController::class, 'pause']);
    Route::post('/mock-attempts/{mockAttempt}/resume', [MockAttemptController::class, 'resume']);
    Route::post('/mock-attempts/{mockAttempt}/violation', [MockAttemptController::class, 'violation']);
    Route::post('/mock-attempts/{mockAttempt}/submit', [MockAttemptController::class, 'submit']);
    Route::post('/mock-attempts/{mockAttempt}/report-question', [TaxonomyQuestionReportController::class, 'store'])->middleware('throttle:15,1');
    Route::get('/student/notifications', [AppNotificationController::class, 'index']);
    Route::post('/student/notifications/read-all', [AppNotificationController::class, 'markAllRead']);
    Route::post('/student/notifications/{appNotification}/read', [AppNotificationController::class, 'markRead']);
    Route::delete('/student/notifications/{appNotification}', [AppNotificationController::class, 'destroy']);
    Route::delete('/student/notifications', [AppNotificationController::class, 'clear']);

    Route::middleware('throttle:vini-chat')->group(function () {
        Route::post('/vini/chat', [ViniChatController::class, 'store'])->name('api.vini.chat.store');
        Route::get('/vini/chat/status/{id}', [ViniChatStatusController::class, 'show'])->name('api.vini.chat.status');
        Route::get('/vini/chat/sync', [ViniChatSyncController::class, 'show'])->name('api.vini.chat.sync');
    });
    Route::post('/vini/responses/{requestId}/report', [ViniResponseReportController::class, 'store'])
        ->whereUuid('requestId')
        ->middleware('throttle:10,1')
        ->name('api.vini.responses.report');
});
