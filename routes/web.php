<?php

use App\Http\Controllers\Admin\AccountDeletionRequestController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminBackupController;
use App\Http\Controllers\Admin\AdminBackupRestoreController;
use App\Http\Controllers\Admin\AdminMailController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\AiQuestionWorkspaceController;
use App\Http\Controllers\Admin\AndroidErrorReportController;
use App\Http\Controllers\Admin\CommunityController as AdminCommunityController;
use App\Http\Controllers\Admin\FooterSectionController;
use App\Http\Controllers\Admin\HomeExamCategoryController;
use App\Http\Controllers\Admin\HomeBannerController;
use App\Http\Controllers\Admin\JobsAdminAdmitCardController;
use App\Http\Controllers\Admin\JobsAdminAnswerKeyController;
use App\Http\Controllers\Admin\JobsAdminDateController;
use App\Http\Controllers\Admin\JobsAdminDashboardController;
use App\Http\Controllers\Admin\JobsAdminImportantLinkController;
use App\Http\Controllers\Admin\JobsAdminNotificationAnalyticsController;
use App\Http\Controllers\Admin\JobsAdminNotificationCampaignController;
use App\Http\Controllers\Admin\JobsAdminNotificationDeviceController;
use App\Http\Controllers\Admin\JobsAdminNotificationDeliveryController;
use App\Http\Controllers\Admin\JobsAdminNotificationExportController;
use App\Http\Controllers\Admin\JobsAdminNotificationOperationalAlertController;
use App\Http\Controllers\Admin\JobsAdminNotificationRetryController;
use App\Http\Controllers\Admin\JobsAdminResultController;
use App\Http\Controllers\Admin\JobsAdminUpdateController;
use App\Http\Controllers\Admin\JobsAdminWorkspaceController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\ReferralController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\TaxonomyQuestionReportController as AdminTaxonomyQuestionReportController;
use App\Http\Controllers\Admin\SystemAlertSettingController;
use App\Http\Controllers\Admin\SystemHealthController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\TaxonomyWorkspaceController;
use App\Http\Controllers\Admin\ViniReviewQueueController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\JobAlertDeviceController;
use App\Http\Controllers\JobAlertPreferenceController;
use App\Http\Controllers\JobNotificationClickController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\JobsPortalController;
use App\Http\Controllers\Partner\Admin\PartnerAdminAuthController;
use App\Http\Controllers\Partner\Admin\PartnerAdminController;
use App\Http\Controllers\Partner\PartnerAgreementController;
use App\Http\Controllers\Partner\PartnerPortalController;
use App\Http\Controllers\Partner\PartnerRegistrationController;
use App\Http\Controllers\Partner\PartnerSessionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReferralLandingController;
use App\Http\Controllers\SiteRouteController;
use App\Http\Controllers\Student\StudentShellController;
use App\Http\Controllers\UpgradeAccessController;
use App\Services\FooterPageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteRouteController::class, 'home'])->name('home');
Route::get('/health', [SiteRouteController::class, 'health'])->name('health');
Route::middleware(['auth', 'admin'])->prefix('jobs/admin')->name('jobs.admin.')->group(function () {
    Route::get('/', [SiteRouteController::class, 'jobsAdminHome'])->name('home');
    Route::get('/dashboard', JobsAdminDashboardController::class)->name('dashboard');
    Route::get('/job-posts', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'job-posts')->name('job-posts.index');
    Route::get('/categories', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'categories')->name('categories.index');
    Route::get('/organizations', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'organizations')->name('organizations.index');
    Route::post('/organizations', [JobsAdminWorkspaceController::class, 'storeOrganization'])->name('organizations.store');
    Route::post('/departments', [JobsAdminWorkspaceController::class, 'storeDepartment'])->name('departments.store');
    Route::get('/locations', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'locations')->name('locations.index');
    Route::get('/job-types', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'job-types')->name('job-types.index');
    Route::get('/results', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'results')->name('results.index');
    Route::get('/admit-cards', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'admit-cards')->name('admit-cards.index');
    Route::get('/answer-keys', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'answer-keys')->name('answer-keys.index');
    Route::get('/featured-updates', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'featured-updates')->name('featured-updates.index');
    Route::get('/seo-slugs', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'seo-slugs')->name('seo-slugs.index');
    Route::get('/settings', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'settings')->name('settings.index');
    Route::get('/system-health', [JobsAdminWorkspaceController::class, 'show'])->defaults('section', 'system-health')->name('system-health.index');
    Route::get('/notifications', [JobsAdminNotificationCampaignController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/create', [JobsAdminNotificationCampaignController::class, 'create'])->name('notifications.create');
    Route::post('/notifications', [JobsAdminNotificationCampaignController::class, 'store'])->name('notifications.store');
    Route::get('/notifications/analytics', [JobsAdminNotificationAnalyticsController::class, 'overview'])->name('notifications.analytics');
    Route::get('/notifications/analytics/campaigns', [JobsAdminNotificationAnalyticsController::class, 'campaigns'])->name('notifications.analytics.campaigns');
    Route::get('/notifications/analytics/deliveries', [JobsAdminNotificationAnalyticsController::class, 'deliveries'])->name('notifications.analytics.deliveries');
    Route::get('/notifications/analytics/retries', [JobsAdminNotificationAnalyticsController::class, 'retries'])->name('notifications.analytics.retries');
    Route::get('/notifications/analytics/devices', [JobsAdminNotificationAnalyticsController::class, 'devices'])->name('notifications.analytics.devices');
    Route::get('/notifications/analytics/preferences', [JobsAdminNotificationAnalyticsController::class, 'preferences'])->name('notifications.analytics.preferences');
    Route::get('/notifications/analytics/events', [JobsAdminNotificationAnalyticsController::class, 'events'])->name('notifications.analytics.events');
    Route::get('/notifications/analytics/providers', [JobsAdminNotificationAnalyticsController::class, 'providers'])->name('notifications.analytics.providers');
    Route::get('/notifications/analytics/alerts', [JobsAdminNotificationAnalyticsController::class, 'alerts'])->name('notifications.analytics.alerts');
    Route::get('/notifications/analytics/export', JobsAdminNotificationExportController::class)->name('notifications.analytics.export');
    Route::post('/notifications/analytics/rebuild', [JobsAdminNotificationAnalyticsController::class, 'rebuild'])->name('notifications.analytics.rebuild');
    Route::post('/notifications/retries/process', [JobsAdminNotificationRetryController::class, 'process'])->name('notifications.retries.process');
    Route::post('/notifications/deliveries/{delivery}/retry', [JobsAdminNotificationDeliveryController::class, 'retry'])->name('notifications.deliveries.retry');
    Route::post('/notifications/retries/{delivery}/retry', [JobsAdminNotificationRetryController::class, 'retry'])->name('notifications.retries.retry');
    Route::post('/notifications/retries/{delivery}/cancel', [JobsAdminNotificationRetryController::class, 'cancel'])->name('notifications.retries.cancel');
    Route::post('/notifications/devices/{device}/disable', [JobsAdminNotificationDeviceController::class, 'disable'])->name('notifications.devices.disable');
    Route::post('/notifications/devices/{device}/reactivate', [JobsAdminNotificationDeviceController::class, 'reactivate'])->name('notifications.devices.reactivate');
    Route::post('/notifications/alerts/{alert}/acknowledge', [JobsAdminNotificationOperationalAlertController::class, 'acknowledge'])->name('notifications.alerts.acknowledge');
    Route::post('/notifications/alerts/{alert}/resolve', [JobsAdminNotificationOperationalAlertController::class, 'resolve'])->name('notifications.alerts.resolve');
    Route::get('/notifications/{campaign}', [JobsAdminNotificationCampaignController::class, 'show'])->name('notifications.show');
    Route::post('/notifications/{campaign}/send', [JobsAdminNotificationCampaignController::class, 'sendNow'])->name('notifications.send');
    Route::post('/notifications/{campaign}/schedule', [JobsAdminNotificationCampaignController::class, 'schedule'])->name('notifications.schedule');
    Route::post('/notifications/{campaign}/cancel', [JobsAdminNotificationCampaignController::class, 'cancel'])->name('notifications.cancel');
    Route::post('/notifications/{campaign}/duplicate', [JobsAdminNotificationCampaignController::class, 'duplicate'])->name('notifications.duplicate');
    Route::get('/create', [JobsAdminUpdateController::class, 'create'])->name('create');
    Route::post('/create', [JobsAdminUpdateController::class, 'store'])->name('store');
    Route::get('/{recruitment}/edit', [JobsAdminUpdateController::class, 'edit'])->name('edit');
    Route::match(['put', 'patch'], '/{recruitment}', [JobsAdminUpdateController::class, 'update'])->name('update');
    Route::post('/{recruitment}/admit-cards', [JobsAdminAdmitCardController::class, 'store'])->name('admit-cards.store');
    Route::put('/{recruitment}/admit-cards/{admitCard}', [JobsAdminAdmitCardController::class, 'update'])->name('admit-cards.update');
    Route::delete('/{recruitment}/admit-cards/{admitCard}', [JobsAdminAdmitCardController::class, 'destroy'])->name('admit-cards.destroy');
    Route::post('/{recruitment}/answer-key-releases', [JobsAdminAnswerKeyController::class, 'store'])->name('answer-key-releases.store');
    Route::put('/{recruitment}/answer-key-releases/{release}', [JobsAdminAnswerKeyController::class, 'update'])->name('answer-key-releases.update');
    Route::delete('/{recruitment}/answer-key-releases/{release}', [JobsAdminAnswerKeyController::class, 'destroy'])->name('answer-key-releases.destroy');
    Route::post('/{recruitment}/answer-key-releases/{release}/items', [JobsAdminAnswerKeyController::class, 'storeItem'])->name('answer-key-releases.items.store');
    Route::put('/{recruitment}/answer-key-releases/{release}/items/{item}', [JobsAdminAnswerKeyController::class, 'updateItem'])->name('answer-key-releases.items.update');
    Route::delete('/{recruitment}/answer-key-releases/{release}/items/{item}', [JobsAdminAnswerKeyController::class, 'destroyItem'])->name('answer-key-releases.items.destroy');
    Route::post('/{recruitment}/results', [JobsAdminResultController::class, 'store'])->name('results.store');
    Route::put('/{recruitment}/results/{result}', [JobsAdminResultController::class, 'update'])->name('results.update');
    Route::delete('/{recruitment}/results/{result}', [JobsAdminResultController::class, 'destroy'])->name('results.destroy');
    Route::post('/{recruitment}/dates', [JobsAdminDateController::class, 'store'])->name('dates.store');
    Route::put('/{recruitment}/dates/{date}', [JobsAdminDateController::class, 'update'])->name('dates.update');
    Route::delete('/{recruitment}/dates/{date}', [JobsAdminDateController::class, 'destroy'])->name('dates.destroy');
    Route::post('/{recruitment}/links', [JobsAdminImportantLinkController::class, 'store'])->name('links.store');
    Route::put('/{recruitment}/links/{link}', [JobsAdminImportantLinkController::class, 'update'])->name('links.update');
    Route::delete('/{recruitment}/links/{link}', [JobsAdminImportantLinkController::class, 'destroy'])->name('links.destroy');
});
Route::get('/jobs', [JobsPortalController::class, 'index'])->name('jobs.index');
Route::get('/jobs/alerts/manage', [JobAlertDeviceController::class, 'manage'])->middleware('throttle:jobs-alerts-manage')->name('jobs.alerts.manage');
Route::post('/jobs/alerts/devices/register', [JobAlertDeviceController::class, 'register'])->middleware('throttle:jobs-alerts-public-write')->name('jobs.alerts.devices.register');
Route::post('/jobs/alerts/web/subscribe', [JobAlertDeviceController::class, 'subscribeWeb'])->middleware('throttle:jobs-alerts-public-write')->name('jobs.alerts.web.subscribe');
Route::post('/jobs/alerts/web/unsubscribe', [JobAlertDeviceController::class, 'unsubscribeWeb'])->middleware('throttle:jobs-alerts-public-write')->name('jobs.alerts.web.unsubscribe');
Route::get('/jobs/alerts/preferences', [JobAlertPreferenceController::class, 'show'])->middleware('throttle:jobs-alerts-public-read')->name('jobs.alerts.preferences.show');
Route::put('/jobs/alerts/preferences', [JobAlertPreferenceController::class, 'update'])->middleware('throttle:jobs-alerts-public-write')->name('jobs.alerts.preferences.update');
Route::post('/jobs/alerts/pause', [JobAlertDeviceController::class, 'pause'])->middleware('throttle:jobs-alerts-public-write')->name('jobs.alerts.pause');
Route::post('/jobs/alerts/resume', [JobAlertDeviceController::class, 'resume'])->middleware('throttle:jobs-alerts-public-write')->name('jobs.alerts.resume');
Route::delete('/jobs/alerts/device', [JobAlertDeviceController::class, 'destroy'])->middleware('throttle:jobs-alerts-public-write')->name('jobs.alerts.device.destroy');
Route::get('/jobs/alerts/click/{deliveryPublicId}', JobNotificationClickController::class)->middleware('throttle:jobs-alerts-click')->name('jobs.alerts.click');
Route::get('/jobs/{slug}', [JobsPortalController::class, 'show'])->name('jobs.show');
Route::get('/jobs-sitemap.xml', [JobsPortalController::class, 'sitemap'])->name('jobs.sitemap');

Route::get('/terms-and-conditions', [LegalPageController::class, 'terms'])->name('legal.terms');
Route::get('/privacy-policy', [LegalPageController::class, 'privacy'])->name('legal.privacy');
Route::get('/contact-us', [LegalPageController::class, 'contact'])->name('legal.contact');
Route::get('/faq', [LegalPageController::class, 'faq'])->name('legal.faq');
Route::get('/refund-and-cancellation', [LegalPageController::class, 'refund'])->name('legal.refund');
Route::get('/refer/{referralCode}', [ReferralLandingController::class, 'show'])->name('referrals.show');
Route::get('/partner', [PartnerPortalController::class, 'landing'])->name('partner.landing');
Route::get('/partner/refer/{referralCode}', [PartnerPortalController::class, 'captureReferral'])->name('partner.refer');
Route::get('/partner/register', [PartnerRegistrationController::class, 'create'])->middleware('partner.guest')->name('partner.register');
Route::post('/partner/register', [PartnerRegistrationController::class, 'store'])->middleware(['partner.guest', 'throttle:5,1'])->name('partner.register.store');
Route::get('/partner/verify/{token}', [PartnerRegistrationController::class, 'verifyScreen'])->middleware('partner.guest')->name('partner.verify');
Route::post('/partner/verify/{token}', [PartnerRegistrationController::class, 'verify'])->middleware('partner.guest')->name('partner.verify.store');
Route::post('/partner/resend/{token}', [PartnerRegistrationController::class, 'resend'])->middleware(['partner.guest', 'throttle:6,1'])->name('partner.resend');
Route::get('/partner/login', [PartnerSessionController::class, 'create'])->middleware('partner.guest')->name('partner.login');
Route::post('/partner/login', [PartnerSessionController::class, 'store'])->middleware(['partner.guest', 'throttle:5,1'])->name('partner.login.store');
Route::get('/footer-pages/{footerPage:slug}', [LegalPageController::class, 'show'])->name('footer-pages.show');
Route::get('/upgrade', UpgradeAccessController::class)->name('upgrade.access');

Route::get('/partner/admin', [SiteRouteController::class, 'partnerAdminHome'])->name('partner.admin.home');

Route::prefix('partner/admin')->name('partner.admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [PartnerAdminAuthController::class, 'create'])->name('login');
        Route::post('/login', [PartnerAdminAuthController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/dashboard', [PartnerAdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/applications', [PartnerAdminController::class, 'applications'])->name('applications');
        Route::post('/applications/{partner}/status', [PartnerAdminController::class, 'updateStatus'])->name('applications.status');
        Route::get('/partners', [PartnerAdminController::class, 'partners'])->name('partners');
        Route::get('/partners/{partner}', [PartnerAdminController::class, 'showPartner'])->name('partners.show');
        Route::post('/partners/{partner}/kyc', [PartnerAdminController::class, 'updateKycStatus'])->name('partners.kyc');
        Route::get('/commissions', [PartnerAdminController::class, 'commissions'])->name('commissions');
        Route::post('/commissions/{partnerCommission}/status', [PartnerAdminController::class, 'updateCommissionStatus'])->name('commissions.status');
        Route::post('/commissions/{partnerCommission}/reverse', [PartnerAdminController::class, 'reverseCommission'])->name('commissions.reverse');
        Route::get('/payouts', [PartnerAdminController::class, 'payouts'])->name('payouts');
        Route::post('/payouts/{partnerPayout}/process', [PartnerAdminController::class, 'processPayout'])->name('payouts.process');
        Route::get('/settings', [PartnerAdminController::class, 'settings'])->name('settings');
        Route::post('/settings', [PartnerAdminController::class, 'updateSettings'])->name('settings.update');
        Route::get('/agreements', [PartnerAdminController::class, 'agreements'])->name('agreements');
        Route::post('/agreements/template', [PartnerAdminController::class, 'updateAgreementTemplate'])->name('agreements.template');
        Route::get('/fraud', [PartnerAdminController::class, 'fraud'])->name('fraud');
    });
});

Route::get('/admin', [SiteRouteController::class, 'adminHome'])->name('admin.home');

Route::middleware(['auth', 'touch-last-seen', 'impersonation.context', 'single.student.session'])->group(function () {
    Route::get('/dashboard', [SiteRouteController::class, 'dashboard'])->name('dashboard');

    Route::get('/upgrade/plans', [BillingController::class, 'index'])->name('billing.plans');
    Route::get('/upgrade/history', [BillingController::class, 'history'])->name('billing.history');
    Route::post('/payments/cashfree/orders', [BillingController::class, 'createCashfreeOrder'])->middleware('throttle:8,1')->name('billing.cashfree.create');
    Route::get('/payments/cashfree/checkout/{paymentOrder}', [BillingController::class, 'checkout'])->name('billing.cashfree.checkout');
    Route::get('/payments/cashfree/return/{paymentOrder}', [BillingController::class, 'cashfreeReturn'])->name('billing.cashfree.return');

    Route::get('/app/{any?}', StudentShellController::class)
        ->where('any', '.*')
        ->name('student.app');
});

Route::middleware('partner.auth')->group(function () {
    Route::get('/partner/dashboard', [PartnerPortalController::class, 'dashboard'])->name('partner.dashboard');
    Route::get('/partner/agreement/preview', [PartnerAgreementController::class, 'preview'])->name('partner.agreement.preview');
    Route::get('/partner/agreement/download', [PartnerAgreementController::class, 'download'])->name('partner.agreement.download');
    Route::post('/partner/agreement/send-otp', [PartnerAgreementController::class, 'sendOtp'])->name('partner.agreement.send-otp');
    Route::post('/partner/agreement/verify', [PartnerAgreementController::class, 'verify'])->name('partner.agreement.verify');
    Route::post('/partner/payouts/request', [PartnerPortalController::class, 'requestWithdrawal'])->name('partner.payouts.request');
    Route::post('/partner/logout', [PartnerSessionController::class, 'destroy'])->name('partner.logout');
});

Route::prefix('student-api')->middleware(['force-json', 'auth', 'touch-last-seen', 'impersonation.context', 'single.student.session'])->group(function () {
    Route::get('/bootstrap', [\App\Http\Controllers\Api\StudentApiController::class, 'bootstrap']);
    Route::get('/v2/bootstrap-shell', [\App\Http\Controllers\Api\StudentApiController::class, 'bootstrapShell']);
    Route::get('/v2/home-summary', [\App\Http\Controllers\Api\StudentApiController::class, 'homeSummary']);
    Route::get('/v2/catalog', [\App\Http\Controllers\Api\StudentApiController::class, 'catalog']);
    Route::get('/v2/mock-center', [\App\Http\Controllers\Api\StudentApiController::class, 'mockCenter']);
    Route::get('/v2/pricing', [\App\Http\Controllers\Api\StudentApiController::class, 'pricing']);
    Route::put('/profile', [\App\Http\Controllers\Api\StudentApiController::class, 'updateProfile'])->middleware('impersonation.protected');
    Route::post('/profile/verify', [\App\Http\Controllers\Api\StudentApiController::class, 'verifyProfileUpdate'])->middleware('impersonation.protected');
    Route::post('/profile/resend', [\App\Http\Controllers\Api\StudentApiController::class, 'resendProfileUpdateOtp'])->middleware(['throttle:6,1', 'impersonation.protected']);
    Route::delete('/profile', [\App\Http\Controllers\Api\StudentApiController::class, 'destroyProfile'])->middleware(['throttle:2,1', 'impersonation.protected']);
    Route::post('/profile/delete-request/withdraw', [\App\Http\Controllers\Api\StudentApiController::class, 'withdrawDeletionRequest'])->middleware(['throttle:6,1', 'impersonation.protected']);
    Route::put('/password', [\App\Http\Controllers\Api\StudentApiController::class, 'updatePassword'])->middleware('impersonation.protected');
    Route::get('/doubts', [\App\Http\Controllers\Api\CommunityController::class, 'index']);
    Route::post('/doubt', [\App\Http\Controllers\Api\CommunityController::class, 'store']);
    Route::get('/doubt/{doubt}', [\App\Http\Controllers\Api\CommunityController::class, 'show']);
    Route::put('/doubt/{doubt}', [\App\Http\Controllers\Api\CommunityController::class, 'updateDoubt']);
    Route::delete('/doubt/{doubt}', [\App\Http\Controllers\Api\CommunityController::class, 'destroyDoubt']);
    Route::post('/reply', [\App\Http\Controllers\Api\CommunityController::class, 'reply']);
    Route::put('/reply/{doubtReply}', [\App\Http\Controllers\Api\CommunityController::class, 'updateReply']);
    Route::delete('/reply/{doubtReply}', [\App\Http\Controllers\Api\CommunityController::class, 'destroyReply']);
    Route::post('/upvote', [\App\Http\Controllers\Api\CommunityController::class, 'upvote']);
    Route::post('/downvote', [\App\Http\Controllers\Api\CommunityController::class, 'downvote']);
    Route::post('/mark-solved', [\App\Http\Controllers\Api\CommunityController::class, 'markSolved']);
    Route::post('/practice-sessions', [\App\Http\Controllers\Api\PracticeSessionController::class, 'store']);
    Route::get('/practice-sessions/{practiceSession}', [\App\Http\Controllers\Api\PracticeSessionController::class, 'show']);
    Route::post('/practice-sessions/{practiceSession}/answer', [\App\Http\Controllers\Api\PracticeSessionController::class, 'answer']);
    Route::post('/practice-sessions/{practiceSession}/complete', [\App\Http\Controllers\Api\PracticeSessionController::class, 'complete']);

    Route::prefix('v2')->group(function () {
        Route::post('/practice-sessions', [\App\Http\Controllers\Api\PracticeSessionController::class, 'store']);
        Route::get('/practice-sessions/{practiceSession}', [\App\Http\Controllers\Api\PracticeSessionController::class, 'show']);
        Route::post('/practice-sessions/{practiceSession}/answer', [\App\Http\Controllers\Api\PracticeSessionController::class, 'answerV2']);
        Route::post('/practice-sessions/{practiceSession}/complete', [\App\Http\Controllers\Api\PracticeSessionController::class, 'complete']);
        Route::post('/mock-tests/{mockTest}/start', [\App\Http\Controllers\Api\MockAttemptController::class, 'store']);
        Route::get('/mock-attempts/{mockAttempt}', [\App\Http\Controllers\Api\MockAttemptController::class, 'show']);
        Route::post('/mock-attempts/{mockAttempt}/answer', [\App\Http\Controllers\Api\MockAttemptController::class, 'answerV2']);
        Route::post('/mock-attempts/{mockAttempt}/submit', [\App\Http\Controllers\Api\MockAttemptController::class, 'submit']);
    });

    Route::post('/mock-tests/{mockTest}/start', [\App\Http\Controllers\Api\MockAttemptController::class, 'store']);
    Route::post('/ai-mocks/generate', [\App\Http\Controllers\Api\AiMockController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/mock-attempts/{mockAttempt}', [\App\Http\Controllers\Api\MockAttemptController::class, 'show']);
    Route::post('/mock-attempts/{mockAttempt}/answer', [\App\Http\Controllers\Api\MockAttemptController::class, 'answer']);
    Route::post('/mock-attempts/{mockAttempt}/pause', [\App\Http\Controllers\Api\MockAttemptController::class, 'pause']);
    Route::post('/mock-attempts/{mockAttempt}/resume', [\App\Http\Controllers\Api\MockAttemptController::class, 'resume']);
    Route::post('/mock-attempts/{mockAttempt}/violation', [\App\Http\Controllers\Api\MockAttemptController::class, 'violation']);
    Route::post('/mock-attempts/{mockAttempt}/submit', [\App\Http\Controllers\Api\MockAttemptController::class, 'submit']);
    Route::post('/mock-attempts/{mockAttempt}/report-question', [\App\Http\Controllers\Api\TaxonomyQuestionReportController::class, 'store'])->middleware('throttle:15,1');
    Route::get('/notifications', [\App\Http\Controllers\Api\AppNotificationController::class, 'index']);
    Route::post('/notifications/read-all', [\App\Http\Controllers\Api\AppNotificationController::class, 'markAllRead']);
    Route::post('/notifications/{appNotification}/read', [\App\Http\Controllers\Api\AppNotificationController::class, 'markRead']);
    Route::delete('/notifications/{appNotification}', [\App\Http\Controllers\Api\AppNotificationController::class, 'destroy']);
    Route::delete('/notifications', [\App\Http\Controllers\Api\AppNotificationController::class, 'clear']);
    Route::post('/play-billing/verify', [\App\Http\Controllers\Api\GooglePlayBillingController::class, 'verify'])->middleware('throttle:12,1');
    Route::post('/play-billing/finalize', [\App\Http\Controllers\Api\GooglePlayBillingController::class, 'finalize'])->middleware('throttle:20,1');
    Route::post('/play-billing/sync', [\App\Http\Controllers\Api\GooglePlayBillingController::class, 'sync'])->middleware('throttle:12,1');
});

Route::post('/payments/cashfree/webhook', [BillingController::class, 'cashfreeWebhook'])->name('billing.cashfree.webhook');

Route::middleware(['auth', 'touch-last-seen', 'impersonation.context', 'single.student.session'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware('impersonation.protected')->name('profile.update');
    Route::post('/profile/verify', [ProfileController::class, 'verifyUpdate'])->middleware('impersonation.protected')->name('profile.update.verify');
    Route::post('/profile/resend', [ProfileController::class, 'resendUpdateOtp'])->middleware('impersonation.protected')->name('profile.update.resend');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('impersonation.protected')->name('profile.destroy');
    Route::post('/profile/delete-request/withdraw', [ProfileController::class, 'withdrawDeletionRequest'])->middleware('impersonation.protected')->name('profile.deletion.withdraw');
    Route::post('/admin/impersonation/leave', [StudentController::class, 'leaveImpersonation'])->name('admin.impersonation.leave');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
    Route::get('/backups', [AdminBackupController::class, 'index'])->name('backups.index');
    Route::post('/backups', [AdminBackupController::class, 'store'])->name('backups.store');
    Route::get('/backups/upload', [AdminBackupController::class, 'upload'])->name('backups.upload');
    Route::post('/backups/upload', [AdminBackupController::class, 'storeUpload'])->name('backups.upload.store');
    Route::post('/backups/import', [AdminBackupController::class, 'import'])->name('backups.import');
    Route::post('/backups/{backup}/validate', [AdminBackupController::class, 'validatePackage'])->name('backups.validate');
    Route::post('/backups/{backup}/dry-run', [AdminBackupController::class, 'dryRun'])->name('backups.dry-run');
    Route::middleware('super_admin')->group(function () {
        Route::get('/backups/restores', [AdminBackupRestoreController::class, 'index'])->name('backups.restores.index');
        Route::get('/backups/{backup}/restore', [AdminBackupRestoreController::class, 'create'])->name('backups.restores.create');
        Route::post('/backups/{backup}/restore/readiness', [AdminBackupRestoreController::class, 'readiness'])->name('backups.restores.readiness');
        Route::post('/backups/{backup}/restore/request', [AdminBackupRestoreController::class, 'store'])->name('backups.restores.store');
        Route::get('/backups/restores/{restore}', [AdminBackupRestoreController::class, 'show'])->name('backups.restores.show');
        Route::post('/backups/restores/{restore}/approve', [AdminBackupRestoreController::class, 'approve'])->name('backups.restores.approve');
        Route::post('/backups/restores/{restore}/execute', [AdminBackupRestoreController::class, 'execute'])->name('backups.restores.execute');
        Route::post('/backups/restores/{restore}/cancel', [AdminBackupRestoreController::class, 'cancel'])->name('backups.restores.cancel');
        Route::get('/backups/restores/{restore}/report', [AdminBackupRestoreController::class, 'report'])->name('backups.restores.report');
    });
    Route::get('/exams', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.exams.index')->defaults('status', 'Exam management now lives in the content taxonomy workspace.')->name('exams.index');
    Route::post('/exams', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.exams.index')->defaults('status', 'Exam management now lives in the content taxonomy workspace.')->name('exams.store');
    Route::put('/exams/{exam}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.exams.index')->defaults('status', 'Exam management now lives in the content taxonomy workspace.')->name('exams.update');
    Route::delete('/exams/{exam}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.exams.index')->defaults('status', 'Exam management now lives in the content taxonomy workspace.')->name('exams.destroy');
    Route::post('/exams/{exam}/subjects', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.subjects.index')->defaults('status', 'Subjects now live in the content taxonomy workspace.')->name('exams.subjects.store');
    Route::put('/subjects/{subject}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.subjects.index')->defaults('status', 'Subjects now live in the content taxonomy workspace.')->name('subjects.update');
    Route::delete('/subjects/{subject}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.subjects.index')->defaults('status', 'Subjects now live in the content taxonomy workspace.')->name('subjects.destroy');
    Route::get('/topics', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.master-topics.index')->defaults('status', 'Master topics now live in the content taxonomy workspace.')->name('topics.index');
    Route::post('/topics', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.master-topics.index')->defaults('status', 'Master topics now live in the content taxonomy workspace.')->name('topics.store');
    Route::post('/topics/bulk', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.master-topics.index')->defaults('status', 'Master topics now live in the content taxonomy workspace.')->name('topics.bulk');
    Route::post('/subjects/{subject}/topics', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.master-topics.index')->defaults('status', 'Master topics now live in the content taxonomy workspace.')->name('subjects.topics.store');
    Route::put('/topics/{topic}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.master-topics.index')->defaults('status', 'Master topics now live in the content taxonomy workspace.')->name('topics.update');
    Route::delete('/topics/{topic}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.master-topics.index')->defaults('status', 'Master topics now live in the content taxonomy workspace.')->name('topics.destroy');

    Route::get('/questions', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.index')->defaults('status', 'Questions now live in the content taxonomy workspace.')->name('questions.index');
    Route::post('/questions', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.index')->defaults('status', 'Questions now live in the content taxonomy workspace.')->name('questions.store');
    Route::put('/questions/{question}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.index')->defaults('status', 'Questions now live in the content taxonomy workspace.')->name('questions.update');
    Route::delete('/questions/{question}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.index')->defaults('status', 'Questions now live in the content taxonomy workspace.')->name('questions.destroy');
    Route::post('/questions/bulk-status', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.index')->defaults('status', 'Questions now live in the content taxonomy workspace.')->name('questions.bulk-status');
    Route::get('/questions/export', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.index')->defaults('status', 'Question exports now live in the content taxonomy workspace.')->name('questions.export');
    Route::get('/mocks', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.mocks.index')->name('mocks.index');
    Route::get('/mocks/create', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.mocks.index')->name('mocks.create');
    Route::post('/mocks', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.mocks.index')->name('mocks.store');
    Route::get('/mocks/{mockTest}/edit', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.mocks.index')->name('mocks.edit');
    Route::put('/mocks/{mockTest}', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.mocks.index')->name('mocks.update');
    Route::post('/mocks/{mockTest}/duplicate', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.mocks.index')->name('mocks.duplicate');
    Route::post('/mocks/{mockTest}/status', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.mocks.index')->name('mocks.status');
    Route::get('/question-imports', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.bulk.index')->defaults('status', 'Bulk question import now lives in the content taxonomy workspace.')->name('question-imports.index');
    Route::post('/question-imports/preview', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.bulk.index')->defaults('status', 'Bulk question import now lives in the content taxonomy workspace.')->name('question-imports.preview');
    Route::post('/question-imports/{questionImportBatch}/commit', [SiteRouteController::class, 'legacyAdminRedirect'])->defaults('target', 'admin.taxonomy.questions.bulk.index')->defaults('status', 'Bulk question import now lives in the content taxonomy workspace.')->name('question-imports.commit');

    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/{user}', [StudentController::class, 'show'])->name('students.show');
    Route::put('/students/{user}', [StudentController::class, 'update'])->name('students.update');
    Route::post('/students/{user}/coins', [StudentController::class, 'adjustCoins'])->name('students.coins.adjust');
    Route::post('/students/{user}/notes', [StudentController::class, 'storeNote'])->name('students.notes.store');
    Route::post('/students/{user}/impersonate', [StudentController::class, 'impersonate'])->name('students.impersonate');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('/orders/{paymentOrder}/alternative-billing/retry', [OrderController::class, 'retryAlternativeBillingReport'])->name('orders.alternative-billing.retry');
    Route::get('/account-deletions', [AccountDeletionRequestController::class, 'index'])->name('account-deletions.index');

    Route::get('/mail', [AdminMailController::class, 'index'])->name('mail.index');
    Route::post('/mail', [AdminMailController::class, 'store'])->name('mail.store');
    Route::post('/mail/{thread}/reply', [AdminMailController::class, 'reply'])->name('mail.reply');

    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications', [AdminNotificationController::class, 'store'])->name('notifications.store');
    Route::get('/home-banners', [HomeBannerController::class, 'index'])->name('home-banners.index');
    Route::post('/home-banners', [HomeBannerController::class, 'store'])->name('home-banners.store');
    Route::put('/home-banners/settings', [HomeBannerController::class, 'updateSettings'])->name('home-banners.settings.update');
    Route::put('/home-banners/{marketingAsset}', [HomeBannerController::class, 'update'])->name('home-banners.update');
    Route::delete('/home-banners/{marketingAsset}', [HomeBannerController::class, 'destroy'])->name('home-banners.destroy');
    Route::get('/exam-categories', [HomeExamCategoryController::class, 'index'])->name('exam-categories.index');
    Route::post('/exam-categories', [HomeExamCategoryController::class, 'store'])->name('exam-categories.store');
    Route::put('/exam-categories/{homeExamCategory}', [HomeExamCategoryController::class, 'update'])->name('exam-categories.update');
    Route::delete('/exam-categories/{homeExamCategory}', [HomeExamCategoryController::class, 'destroy'])->name('exam-categories.destroy');

    Route::get('/settings/weakness-system', [SettingsController::class, 'weaknessSystem'])->name('settings.weakness-system');
    Route::get('/ai-questions', [AiQuestionWorkspaceController::class, 'index'])->name('ai-questions.index');
    Route::get('/ai-questions/create', [AiQuestionWorkspaceController::class, 'create'])->name('ai-questions.create');
    Route::post('/ai-questions', [AiQuestionWorkspaceController::class, 'store'])->name('ai-questions.store');
    Route::get('/ai-questions/{aiQuestionJob}', [AiQuestionWorkspaceController::class, 'show'])->name('ai-questions.show');
    Route::put('/ai-questions/{aiQuestionJob}/categories/{aiQuestionJobCategory}', [AiQuestionWorkspaceController::class, 'updateCategory'])->name('ai-questions.categories.update');
    Route::post('/ai-questions/{aiQuestionJob}/categories/{aiQuestionJobCategory}/manual-batches', [AiQuestionWorkspaceController::class, 'storeManualBatch'])->name('ai-questions.categories.manual-batches.store');
    Route::post('/ai-questions/{aiQuestionJob}/categories/{aiQuestionJobCategory}/approve-ready', [AiQuestionWorkspaceController::class, 'approveReadyCategory'])->name('ai-questions.categories.approve-ready');
    Route::post('/ai-questions/{aiQuestionJob}/run-next-batch', [AiQuestionWorkspaceController::class, 'runNextBatch'])->name('ai-questions.run-next-batch');
    Route::put('/ai-questions/{aiQuestionJob}/questions/{aiGeneratedQuestion}', [AiQuestionWorkspaceController::class, 'updateQuestion'])->name('ai-questions.questions.update');
    Route::post('/ai-questions/{aiQuestionJob}/questions/{aiGeneratedQuestion}/approve', [AiQuestionWorkspaceController::class, 'approveQuestion'])->name('ai-questions.questions.approve');
    Route::post('/ai-questions/{aiQuestionJob}/questions/{aiGeneratedQuestion}/flag', [AiQuestionWorkspaceController::class, 'flagQuestion'])->name('ai-questions.questions.flag');
    Route::post('/ai-questions/{aiQuestionJob}/import-approved', [AiQuestionWorkspaceController::class, 'importApproved'])->name('ai-questions.import-approved');
    Route::get('/ai-questions/{aiQuestionJob}/export/{format?}', [AiQuestionWorkspaceController::class, 'export'])->name('ai-questions.export');
    Route::get('/ai-questions/{aiQuestionJob}/export-review/{format?}', [AiQuestionWorkspaceController::class, 'exportReview'])->name('ai-questions.export-review');
    Route::get('/android-errors', [AndroidErrorReportController::class, 'index'])->name('android-errors.index');
    Route::post('/android-errors/{mobileAppErrorReport}/review', [AndroidErrorReportController::class, 'review'])->name('android-errors.review');
    Route::get('/reported-questions', [AdminTaxonomyQuestionReportController::class, 'index'])->name('reported-questions.index');
    Route::patch('/reported-questions/{taxonomyQuestion}/status', [AdminTaxonomyQuestionReportController::class, 'updateStatus'])->name('reported-questions.status');
    Route::get('/community', [AdminCommunityController::class, 'index'])->name('community.index');
    Route::post('/community', [AdminCommunityController::class, 'store'])->name('community.store');
    Route::post('/community/{doubt}/pin', [AdminCommunityController::class, 'pin'])->name('community.pin');
    Route::post('/community/{doubt}/review', [AdminCommunityController::class, 'reviewPost'])->name('community.review');
    Route::delete('/community/{doubt}', [AdminCommunityController::class, 'destroy'])->name('community.destroy');
    Route::post('/community/replies/{doubtReply}/review', [AdminCommunityController::class, 'reviewReply'])->name('community.replies.review');
    Route::delete('/community/replies/{doubtReply}', [AdminCommunityController::class, 'destroyReply'])->name('community.replies.destroy');
    Route::put('/community/users/{user}', [AdminCommunityController::class, 'toggleUser'])->name('community.users.toggle');

    Route::get('/pricing', [PricingController::class, 'index'])->name('pricing.index');
    Route::post('/pricing', [PricingController::class, 'store'])->name('pricing.store');
    Route::put('/pricing/{pricingPlan}', [PricingController::class, 'update'])->name('pricing.update');
    Route::delete('/pricing/{pricingPlan}', [PricingController::class, 'destroy'])->name('pricing.destroy');

    Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals.index');

    Route::prefix('taxonomy')->name('taxonomy.')->group(function () {
        Route::get('/', [TaxonomyWorkspaceController::class, 'dashboard'])->name('dashboard');
        Route::get('/mocks', [TaxonomyWorkspaceController::class, 'mocksIndex'])->name('mocks.index');
        Route::post('/mocks', [TaxonomyWorkspaceController::class, 'storeMock'])->name('mocks.store');
        Route::get('/mocks/registry', [TaxonomyWorkspaceController::class, 'mocksRegistry'])->name('mocks.registry');
        Route::get('/mocks/{taxonomyMock}', [TaxonomyWorkspaceController::class, 'showMock'])->name('mocks.show');
        Route::get('/mocks/{taxonomyMock}/questions/import/sample-excel', [TaxonomyWorkspaceController::class, 'mockQuestionsImportSampleExcel'])->name('mocks.questions.import.sample-excel');
        Route::post('/mocks/{taxonomyMock}/questions/import', [TaxonomyWorkspaceController::class, 'mockQuestionsImportStore'])->name('mocks.questions.import.store');
        Route::post('/mocks/{taxonomyMock}/questions/import/commit', [TaxonomyWorkspaceController::class, 'mockQuestionsImportCommit'])->name('mocks.questions.import.commit');
        Route::put('/mocks/{taxonomyMock}/questions/import/preview/{rowIndex}', [TaxonomyWorkspaceController::class, 'mockQuestionsImportPreviewUpdate'])->name('mocks.questions.import.preview.update');
        Route::delete('/mocks/{taxonomyMock}/questions/import/preview/{rowIndex}', [TaxonomyWorkspaceController::class, 'mockQuestionsImportPreviewDestroy'])->name('mocks.questions.import.preview.destroy');
        Route::get('/mocks/{taxonomyMock}/edit', [TaxonomyWorkspaceController::class, 'editMock'])->name('mocks.edit');
        Route::put('/mocks/{taxonomyMock}', [TaxonomyWorkspaceController::class, 'updateMock'])->name('mocks.update');
        Route::delete('/mocks/{taxonomyMock}', [TaxonomyWorkspaceController::class, 'destroyMock'])->name('mocks.destroy');

        Route::get('/expert-mocks', [TaxonomyWorkspaceController::class, 'expertMocksIndex'])->name('expert-mocks.index');
        Route::post('/expert-mocks', [TaxonomyWorkspaceController::class, 'storeExpertMock'])->name('expert-mocks.store');
        Route::get('/expert-mocks/{taxonomyMock}', [TaxonomyWorkspaceController::class, 'showExpertMock'])->name('expert-mocks.show');
        Route::put('/expert-mocks/{taxonomyMock}', [TaxonomyWorkspaceController::class, 'updateExpertMock'])->name('expert-mocks.update');
        Route::delete('/expert-mocks/{taxonomyMock}/questions/{taxonomyMockQuestion}', [TaxonomyWorkspaceController::class, 'destroyExpertMockQuestion'])->name('expert-mocks.questions.destroy');
        Route::post('/expert-mocks/{taxonomyMock}/questions/{taxonomyMockQuestion}/move', [TaxonomyWorkspaceController::class, 'moveExpertMockQuestion'])->name('expert-mocks.questions.move');
        Route::put('/expert-mocks/{taxonomyMock}/questions/{taxonomyMockQuestion}/replace', [TaxonomyWorkspaceController::class, 'replaceExpertMockQuestion'])->name('expert-mocks.questions.replace');

        Route::get('/exams', [TaxonomyWorkspaceController::class, 'examsIndex'])->name('exams.index');
        Route::post('/exams', [TaxonomyWorkspaceController::class, 'storeExam'])->name('exams.store');
        Route::put('/exams/{taxonomyExam}', [TaxonomyWorkspaceController::class, 'updateExam'])->name('exams.update');
        Route::delete('/exams/{taxonomyExam}', [TaxonomyWorkspaceController::class, 'destroyExam'])->name('exams.destroy');

        Route::get('/subjects', [TaxonomyWorkspaceController::class, 'subjectsIndex'])->name('subjects.index');
        Route::post('/subjects', [TaxonomyWorkspaceController::class, 'storeSubject'])->name('subjects.store');
        Route::put('/subjects/{taxonomySubject}', [TaxonomyWorkspaceController::class, 'updateSubject'])->name('subjects.update');
        Route::delete('/subjects/{taxonomySubject}', [TaxonomyWorkspaceController::class, 'destroySubject'])->name('subjects.destroy');

        Route::get('/master-topics', [TaxonomyWorkspaceController::class, 'masterTopicsIndex'])->name('master-topics.index');
        Route::post('/master-topics', [TaxonomyWorkspaceController::class, 'storeMasterTopic'])->name('master-topics.store');
        Route::put('/master-topics/{taxonomyMasterTopic}', [TaxonomyWorkspaceController::class, 'updateMasterTopic'])->name('master-topics.update');
        Route::delete('/master-topics/{taxonomyMasterTopic}', [TaxonomyWorkspaceController::class, 'destroyMasterTopic'])->name('master-topics.destroy');

        Route::get('/category-topics', [TaxonomyWorkspaceController::class, 'categoryTopicsIndex'])->name('categories.index');
        Route::post('/category-topics', [TaxonomyWorkspaceController::class, 'storeCategoryTopic'])->name('categories.store');
        Route::put('/category-topics/{taxonomyCategoryTopic}', [TaxonomyWorkspaceController::class, 'updateCategoryTopic'])->name('categories.update');
        Route::delete('/category-topics/{taxonomyCategoryTopic}', [TaxonomyWorkspaceController::class, 'destroyCategoryTopic'])->name('categories.destroy');

        Route::get('/questions', [TaxonomyWorkspaceController::class, 'questionsIndex'])->name('questions.index');
        Route::get('/questions/export/excel', [TaxonomyWorkspaceController::class, 'questionsExportExcel'])->name('questions.export.excel');
        Route::post('/questions', [TaxonomyWorkspaceController::class, 'storeQuestion'])->name('questions.store');
        Route::post('/questions/bulk-delete', [TaxonomyWorkspaceController::class, 'destroySelectedQuestions'])->name('questions.bulk-delete');
        Route::post('/questions/bulk-restore', [TaxonomyWorkspaceController::class, 'restoreSelectedQuestions'])->name('questions.bulk-restore');
        Route::post('/questions/bulk-force-delete', [TaxonomyWorkspaceController::class, 'forceDeleteSelectedQuestions'])->name('questions.bulk-force-delete');
        Route::put('/questions/{taxonomyQuestion}', [TaxonomyWorkspaceController::class, 'updateQuestion'])->name('questions.update');
        Route::delete('/questions/{taxonomyQuestion}', [TaxonomyWorkspaceController::class, 'destroyQuestion'])->name('questions.destroy');
        Route::post('/questions/{questionId}/restore', [TaxonomyWorkspaceController::class, 'restoreQuestion'])->name('questions.restore');
        Route::post('/questions/{questionId}/force-delete', [TaxonomyWorkspaceController::class, 'forceDeleteQuestion'])->name('questions.force-delete');
        Route::get('/questions/bulk', [TaxonomyWorkspaceController::class, 'bulkQuestionsIndex'])->name('questions.bulk.index');
        Route::get('/questions/bulk/sample-excel/{mode?}', [TaxonomyWorkspaceController::class, 'bulkQuestionsSampleExcel'])->name('questions.bulk.sample-excel');
        Route::post('/questions/bulk', [TaxonomyWorkspaceController::class, 'bulkQuestionsStore'])->name('questions.bulk.store');
        Route::post('/questions/bulk/commit', [TaxonomyWorkspaceController::class, 'bulkQuestionsCommit'])->name('questions.bulk.commit');
        Route::put('/questions/bulk/preview/{rowIndex}', [TaxonomyWorkspaceController::class, 'bulkQuestionsPreviewUpdate'])->name('questions.bulk.preview.update');
        Route::delete('/questions/bulk/preview/{rowIndex}', [TaxonomyWorkspaceController::class, 'bulkQuestionsPreviewDestroy'])->name('questions.bulk.preview.destroy');
    });

    Route::any('/taxonomy-v2/{path?}', [SiteRouteController::class, 'taxonomyV2'])->where('path', '.*');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings/branding', [SettingsController::class, 'updateBranding'])->name('settings.branding.update');
    Route::put('/settings/ai', [SettingsController::class, 'updateAi'])->name('settings.ai.update');
    Route::put('/settings/ai-questions', [SettingsController::class, 'updateAiQuestions'])->name('settings.ai-questions.update');
    Route::put('/settings/vini', [SettingsController::class, 'updateVini'])->name('settings.vini.update');
    Route::patch('/settings/vini/toggle', [SettingsController::class, 'toggleVini'])->name('settings.vini.toggle');
    Route::put('/settings/smtp', [SettingsController::class, 'updateSmtp'])->name('settings.smtp.update');
    Route::post('/settings/smtp/test-mail', [SettingsController::class, 'sendTestMail'])->name('settings.smtp.test-mail');
    Route::put('/settings/whatsapp', [SettingsController::class, 'updateWhatsapp'])->name('settings.whatsapp.update');
    Route::post('/settings/whatsapp/diagnose', [SettingsController::class, 'diagnoseWhatsapp'])->name('settings.whatsapp.diagnose');
    Route::post('/settings/whatsapp/test-send', [SettingsController::class, 'sendTestWhatsapp'])->name('settings.whatsapp.test-send');
    Route::put('/settings/payments', [SettingsController::class, 'updatePayments'])->name('settings.payments.update');
    Route::put('/settings/onesignal', [SettingsController::class, 'updateOneSignal'])->name('settings.onesignal.update');
    Route::get('/settings/footer-section', [FooterSectionController::class, 'index'])->name('footer-section.index');
    Route::post('/settings/footer-section', [FooterSectionController::class, 'store'])->name('footer-section.store');
    Route::put('/settings/footer-section/{footerPage}', [FooterSectionController::class, 'update'])->name('footer-section.update');
    Route::delete('/settings/footer-section/{footerPage}', [FooterSectionController::class, 'destroy'])->name('footer-section.destroy');
    Route::put('/settings/rules/{planAccessRule}', [SettingsController::class, 'updateRule'])->name('settings.rules.update');
    Route::get('/ai-questions', [AiQuestionWorkspaceController::class, 'index'])->name('ai-questions.index');
    Route::get('/ai-questions/create', [AiQuestionWorkspaceController::class, 'create'])->name('ai-questions.create');
    Route::post('/ai-questions', [AiQuestionWorkspaceController::class, 'store'])->name('ai-questions.store');
    Route::get('/ai-questions/{aiQuestionJob}', [AiQuestionWorkspaceController::class, 'show'])->name('ai-questions.show');
    Route::put('/ai-questions/{aiQuestionJob}/categories/{aiQuestionJobCategory}', [AiQuestionWorkspaceController::class, 'updateCategory'])->name('ai-questions.categories.update');
    Route::post('/ai-questions/{aiQuestionJob}/categories/{aiQuestionJobCategory}/manual-batches', [AiQuestionWorkspaceController::class, 'storeManualBatch'])->name('ai-questions.categories.manual-batches.store');
    Route::post('/ai-questions/{aiQuestionJob}/categories/{aiQuestionJobCategory}/approve-ready', [AiQuestionWorkspaceController::class, 'approveReadyCategory'])->name('ai-questions.categories.approve-ready');
    Route::post('/ai-questions/{aiQuestionJob}/pause', [AiQuestionWorkspaceController::class, 'pause'])->name('ai-questions.pause');
    Route::post('/ai-questions/{aiQuestionJob}/resume', [AiQuestionWorkspaceController::class, 'resume'])->name('ai-questions.resume');
    Route::post('/ai-questions/{aiQuestionJob}/run-next-batch', [AiQuestionWorkspaceController::class, 'runNextBatch'])->name('ai-questions.run-next-batch');
    Route::put('/ai-questions/{aiQuestionJob}/questions/{aiGeneratedQuestion}', [AiQuestionWorkspaceController::class, 'updateQuestion'])->name('ai-questions.questions.update');
    Route::post('/ai-questions/{aiQuestionJob}/questions/{aiGeneratedQuestion}/approve', [AiQuestionWorkspaceController::class, 'approveQuestion'])->name('ai-questions.questions.approve');
    Route::post('/ai-questions/{aiQuestionJob}/questions/{aiGeneratedQuestion}/flag', [AiQuestionWorkspaceController::class, 'flagQuestion'])->name('ai-questions.questions.flag');
    Route::post('/ai-questions/{aiQuestionJob}/import-approved', [AiQuestionWorkspaceController::class, 'importApproved'])->name('ai-questions.import-approved');
    Route::get('/ai-questions/{aiQuestionJob}/export/{format?}', [AiQuestionWorkspaceController::class, 'export'])->name('ai-questions.export');
    Route::delete('/ai-questions/{aiQuestionJob}', [AiQuestionWorkspaceController::class, 'destroy'])->name('ai-questions.destroy');
    Route::post('/students/{user}/whatsapp-notice', [StudentController::class, 'sendWhatsAppNotice'])->name('students.whatsapp-notice');
    Route::get('/vini/review-queue', [ViniReviewQueueController::class, 'index'])->name('vini.review.index');
    Route::get('/vini/review-queue/{viniReviewQueue}', [ViniReviewQueueController::class, 'show'])->name('vini.review.show');
    Route::post('/vini/review-queue/{viniReviewQueue}/approve', [ViniReviewQueueController::class, 'approve'])->name('vini.review.approve');
    Route::post('/vini/review-queue/{viniReviewQueue}/reject', [ViniReviewQueueController::class, 'reject'])->name('vini.review.reject');
    Route::post('/vini/review-queue/{viniReviewQueue}/fix', [ViniReviewQueueController::class, 'fix'])->name('vini.review.fix');
});

Route::middleware(['auth', 'admin', 'super_admin'])->prefix('admin/system-health')->name('admin.system-health.')->group(function () {
    Route::get('/', [SystemHealthController::class, 'index'])->name('index');
    Route::post('/refresh', [SystemHealthController::class, 'refresh'])->name('refresh');
    Route::post('/test-email', [SystemHealthController::class, 'sendTestEmail'])->name('test-email');
    Route::put('/alerts/{alert}/resolve', [SystemHealthController::class, 'resolve'])->name('alerts.resolve');
    Route::get('/settings', [SystemAlertSettingController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SystemAlertSettingController::class, 'update'])->name('settings.update');
});

require __DIR__.'/auth.php';
