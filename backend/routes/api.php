<?php
use App\Http\Controllers\Api\V1\Admin\AuditController;
use App\Http\Controllers\Api\V1\Admin\MediaController;
use App\Http\Controllers\Api\V1\Admin\ReadinessController;
use App\Http\Controllers\Api\V1\Admin\SettingsController;
use App\Http\Controllers\Api\V1\Admin\IntegrationSettingsController;
use App\Http\Controllers\Api\V1\Admin\WebsiteBrandingController;
use App\Http\Controllers\Api\V1\Admin\WebsiteCmsController;
use App\Http\Controllers\Api\V1\Admin\AuthAuditController;
use App\Http\Controllers\Api\V1\Admin\StudentAccountController;
use App\Http\Controllers\Api\V1\Admin\StudentDirectoryController;
use App\Http\Controllers\Api\V1\Admin\StudentInsightController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\StudentQuestionReportController;
use App\Http\Controllers\Api\V1\StudentPlayerUtilityController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\VersionController;
use App\Http\Controllers\Api\V1\ExamCatalogController;
use App\Http\Controllers\Api\V1\Admin\ExamManagementController;
use App\Http\Controllers\Api\V1\Admin\ExamSyllabusAdminController;
use App\Http\Controllers\Api\V1\Admin\TaxonomyImportController;
use App\Http\Controllers\Api\V1\Admin\TaxonomyController;
use App\Http\Controllers\Api\V1\Admin\QuestionPatternController;
use App\Http\Controllers\Api\V1\Admin\QuestionBankController;
use App\Http\Controllers\Api\V1\Admin\QuestionImportController;
use App\Http\Controllers\Api\V1\Admin\CentralQuestionImportController;
use App\Http\Controllers\Api\V1\Admin\QuestionReportController;
use App\Http\Controllers\Api\V1\Admin\QuestionPoolController;
use App\Http\Controllers\Api\V1\Admin\MockManagementController;
use App\Http\Controllers\Api\V1\Admin\FixedPaperWorkspaceController;
use App\Http\Controllers\Api\V1\MockCatalogController;
use App\Http\Controllers\Api\V1\TestAttemptController;
use App\Http\Controllers\Api\V1\Admin\TestAttemptMonitorController;
use App\Http\Controllers\Api\V1\TestResultController;
use App\Http\Controllers\Api\V1\StudentWeaknessController;
use App\Http\Controllers\Api\V1\Admin\WeaknessManagementController;
use App\Http\Controllers\Api\V1\Admin\TestResultManagementController;
use App\Http\Controllers\Api\V1\PracticeController;
use App\Http\Controllers\Api\V1\RecoveryRevisionController;
use App\Http\Controllers\Api\V1\Admin\RecoveryManagementController;
use App\Http\Controllers\Api\V1\Admin\PracticeManagementController;
use App\Http\Controllers\Api\V1\Admin\AdminConsoleController;
use App\Http\Controllers\Api\V1\Admin\AdminStaffController;
use App\Http\Controllers\Api\V1\Admin\AdminSupportController;
use App\Http\Controllers\Api\V1\Admin\AdminContentController;
use App\Http\Controllers\Api\V1\Admin\AdminNoticeController;
use App\Http\Controllers\Api\V1\PublicContentController;
use App\Http\Controllers\Api\V1\StudentSupportController;
use App\Http\Controllers\Api\V1\StudentNotificationController;
use App\Http\Controllers\Api\V1\PublicContactController;
use App\Http\Controllers\Api\V1\Admin\PublicContactInboxController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Admin\DynamicAppController;
use App\Http\Controllers\Api\V1\Admin\DynamicAppBuilderController;
use App\Http\Controllers\Api\V1\Admin\DynamicAppMediaController;
use App\Http\Controllers\Api\V2\DynamicAppPublicController;
use App\Http\Controllers\Api\V2\DynamicAppPresentationsController;
use App\Http\Controllers\Api\V1\Admin\DynamicAppPresentationController;
use App\Http\Controllers\Api\V2\DynamicAppPreviewRedemptionController;
use App\Http\Controllers\Api\V1\Admin\DynamicAppPreviewIssueController;
use App\Http\Controllers\Api\V1\Gsm\{GsmPublicController,GsmSupporterController,StudentAddressController,GsmAdminController};
use App\Http\Controllers\Api\V1\Billing\{StudentBillingController,ProviderWebhookController,AdminBillingController};
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
// Harden numeric route parameters before PHP typed controller dispatch.
Route::pattern('role','[0-9]+');
Route::pattern('ticket','[0-9]+');
Route::pattern('content','[0-9]+');
Route::pattern('notice','[0-9]+');
Route::pattern('attempt','[0-9]+');
Route::pattern('session','[0-9]+');
Route::pattern('position','[0-9]+');
Route::pattern('media','[0-9]+');
Route::pattern('result','[0-9]+');
Route::pattern('dispute','[0-9]+');
Route::pattern('concept','[0-9]+');
Route::pattern('version','[0-9]+');
// V1 clients use personal access tokens (Authorization: Bearer) and deliberately
// omit browser credentials. Do not classify same-origin admin/student requests as
// Sanctum cookie sessions, because that would incorrectly require a CSRF cookie.
Route::prefix('v1')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->group(function():void {
    Route::middleware('throttle:public-health')->group(function():void {
        Route::get('system/health',HealthController::class);
        Route::get('system/version',VersionController::class);
        Route::get('website/branding',[WebsiteBrandingController::class,'publicBranding']);
        Route::get('system/push-config',function(\App\Services\Integrations\RuntimeIntegrationConfig $runtime){
            $id=$runtime->value('onesignal','app_id');
            $valid=is_string($id)&&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$id);
            return response()->json(['ok'=>true,'data'=>['enabled'=>$runtime->value('onesignal','enabled')==='true'&&$valid,'app_id'=>$valid?$id:null]]);
        });
    });
    // Part 16: website-only GSM location and contributions. Cashfree confirms payments server-side.
    Route::prefix('gsm')->group(function():void {
        Route::middleware('throttle:auth-public')->group(function():void {
            Route::post('supporter/otp/start',[GsmSupporterController::class,'otpStart']);
            Route::post('supporter/otp/resend',[GsmSupporterController::class,'otpResend']);
            Route::post('supporter/otp/status',[GsmSupporterController::class,'otpStatus']);
            Route::post('supporter/otp/verify',[GsmSupporterController::class,'otpVerify']);
        });
        Route::middleware('throttle:gsm-public')->group(function():void {
            Route::get('districts',[GsmPublicController::class,'districts']);
            Route::get('blocks',[GsmPublicController::class,'blocks']);
            Route::get('villages',[GsmPublicController::class,'villages']);
            Route::get('config',[GsmPublicController::class,'config']);
            Route::get('groups/{group}/status',[GsmPublicController::class,'groupStatus'])->whereNumber('group');
            Route::get('contributions/{id}',[GsmPublicController::class,'status'])->whereUuid('id');
            Route::get('contributions/{id}/certificate',[GsmPublicController::class,'certificate'])->whereUuid('id');
            Route::get('contributions/{id}/banner',[GsmPublicController::class,'banner'])->whereUuid('id');
            Route::get('supporter/session',[GsmSupporterController::class,'session']);
            Route::post('supporter/logout',[GsmSupporterController::class,'logout']);
            Route::put('supporter/draft/location',[GsmSupporterController::class,'saveLocation']);
            Route::post('supporter/draft/details',[GsmSupporterController::class,'saveDetails']);
            Route::post('supporter/draft/complete',[GsmSupporterController::class,'completeRegistration']);
            Route::get('supporter/dashboard',[GsmSupporterController::class,'dashboard']);
            Route::post('supporter/contributions/{id}/checkout',[GsmSupporterController::class,'checkout'])->whereUuid('id');
            Route::post('supporter/contributions/{id}/status',[GsmSupporterController::class,'paymentStatus'])->whereUuid('id');
            Route::get('supporter/contributions/{id}/receipt',[GsmSupporterController::class,'receipt'])->whereUuid('id');
            Route::get('supporter/contributions/{id}/certificate',[GsmSupporterController::class,'certificate'])->whereUuid('id');
            Route::get('supporter/contributions/{id}/banner',[GsmSupporterController::class,'banner'])->whereUuid('id');
        });
        Route::middleware('throttle:auth-public')->group(function():void {
            Route::post('contributions/{id}/checkout',[GsmPublicController::class,'checkout'])->whereUuid('id');
        });
    });
    // Student catalog reads immutable published snapshots. Registration may also
    // show draft exam names as non-selectable roadmap metadata only.
    Route::prefix('exams')->middleware('throttle:student-api')->controller(ExamCatalogController::class)->group(function():void {
        Route::get('/', 'index');
        Route::get('registration-catalog', 'registration');
        Route::get('{exam:slug}', 'show');
        Route::get('{exam:slug}/syllabus', 'syllabus');
        Route::get('{exam:slug}/subjects', 'subjects');
        Route::get('{exam:slug}/subjects/{subject}/topics', 'topics');
        Route::get('{exam:slug}/concepts/{id}', 'concept');
    });
    // Part 06: published mock metadata only. Never serve answer keys from public routes.
    Route::prefix('exams/{exam:slug}')->middleware('throttle:student-api')->group(function():void {
        Route::get('mocks',[MockCatalogController::class,'index']);
        Route::get('mocks/{mock}',[MockCatalogController::class,'show']);
        Route::get('mocks/{mock}/instructions',[MockCatalogController::class,'instructions']);
    });
    Route::prefix('auth')->middleware('throttle:auth-public')->controller(AuthController::class)->group(function():void {
        Route::post('register/start','registerStart');
        Route::post('register/verify','registerVerify');
        Route::post('otp/resend','resend');
        Route::post('otp/status','status');
        Route::post('login/otp/start','loginOtpStart');
        Route::post('login/otp/verify','loginOtpVerify');
        Route::post('password/forgot','forgotPassword');
        Route::post('password/verify','passwordVerify');
        Route::post('password/reset','passwordComplete');
    });
    Route::get('content/{slug}',[PublicContentController::class,'show'])->where('slug','[a-z0-9-]+')->middleware('throttle:student-api');
    Route::post('public/contact',[PublicContactController::class,'create'])->middleware('throttle:auth-public');
    // Part 15: provider callbacks are never treated as a proof of payment until provider requery.
    Route::post('webhooks/google-play',[ProviderWebhookController::class,'google'])->middleware('throttle:student-api');
    Route::post('webhooks/cashfree',[ProviderWebhookController::class,'cashfree'])->middleware('throttle:student-api');
    Route::post('auth/login/password',[AuthController::class,'passwordLogin'])->middleware('throttle:auth-password');
    Route::prefix('auth')->middleware(['auth:sanctum','account.active','throttle:student-api'])->controller(AuthController::class)->group(function():void {
        Route::post('browser/restore','restoreBrowserSession');
        Route::get('me','me');
        Route::post('me/avatar','uploadAvatar');
        Route::delete('me/avatar','deleteAvatar');
        Route::get('me/avatar','avatar');
        Route::get('address',[StudentAddressController::class,'show']);
        Route::post('address',[StudentAddressController::class,'save']);
        Route::post('email-verification/start','emailVerifyStart');
        Route::post('email-verification/verify','emailVerifyComplete');
        Route::patch('me','updateMe');
        Route::put('exam-preferences','preferences');
        Route::post('logout','logout');
        Route::post('account/deletion-request','requestDeletion');
        Route::get('sessions','sessions');
        Route::delete('sessions/{session}','revokeSession');
    });
    // Part 07: secure, owner-scoped attempts. All writes are serialised on the attempt row.
    Route::middleware(['auth:sanctum','abilities:student','account.active','throttle:student-api'])->group(function():void {
        Route::get('student/notifications',[StudentNotificationController::class,'index']);
        // Bookmarks: saving is free, collection requires verified Premium; all context owner-scoped.
        Route::get('student/bookmarks',[StudentPlayerUtilityController::class,'bookmarks']);
        Route::get('student/bookmarks/status',[StudentPlayerUtilityController::class,'bookmarkStatus']);
        Route::post('student/bookmarks/toggle',[StudentPlayerUtilityController::class,'bookmarkToggle']);
        // Practice reporting is always available. Mock/Live reporting requires released review.
        Route::post('student/question-reports',[StudentPlayerUtilityController::class,'report']);
        Route::get('billing/plans',[StudentBillingController::class,'plans']);
        Route::get('billing/entitlement',[StudentBillingController::class,'entitlement']);
        Route::get('billing/history',[StudentBillingController::class,'history']);
        Route::get('billing/cashfree/pending',[StudentBillingController::class,'cashfreePending']);
        Route::post('billing/google/verify',[StudentBillingController::class,'verifyGoogle']);
        // Web checkout does not have a Play external transaction token.
        Route::post('billing/cashfree/orders',[StudentBillingController::class,'cashfreeOrder']);
        Route::post('billing/android/cashfree/orders',[StudentBillingController::class,'androidCashfreeOrder']);
        Route::get('billing/cashfree/orders/{order}',[StudentBillingController::class,'cashfreeStatus']);
        Route::post('student/notifications/{notification}/read',[StudentNotificationController::class,'markRead'])->whereNumber('notification');
        Route::get('student/support/tickets',[StudentSupportController::class,'index']);
        Route::post('student/support/tickets',[StudentSupportController::class,'create']);
        Route::post('exams/{exam:slug}/mocks/{mock}/attempts',[TestAttemptController::class,'start']);
        Route::get('student/exams/{exam:slug}/mocks',[MockCatalogController::class,'student']);
        Route::get('attempts',[TestAttemptController::class,'myAttempts']);
        Route::get('attempts/{attempt}',[TestAttemptController::class,'state']);
        Route::post('attempts/{attempt}/heartbeat',[TestAttemptController::class,'heartbeat']);
        Route::post('attempts/{attempt}/pause',[TestAttemptController::class,'pause']);
        Route::post('attempts/{attempt}/resume',[TestAttemptController::class,'resume']);
        Route::get('attempts/{attempt}/questions/{position}',[TestAttemptController::class,'question']);
        Route::post('attempts/{attempt}/visit',[TestAttemptController::class,'visit']);
        Route::post('attempts/{attempt}/timing',[TestAttemptController::class,'timing']);
        Route::put('attempts/{attempt}/responses/{position}',[TestAttemptController::class,'save']);
        Route::post('attempts/{attempt}/submit',[TestAttemptController::class,'submit']);
        // Part 10: five separate student practice modes with owner-scoped, server-frozen sessions.
        Route::get('exams/{exam:slug}/practice/modes',[PracticeController::class,'modes']);
        Route::get('exams/{exam:slug}/practice/progress',[PracticeController::class,'progress']);
        Route::post('exams/{exam:slug}/practice/sessions',[PracticeController::class,'start']);
        Route::get('student/practice/history',[PracticeController::class,'history']);
        Route::get('student/practice/sessions/{session}',[PracticeController::class,'session']);
        Route::post('student/practice/sessions/{session}/pause',[PracticeController::class,'pause']);
        Route::post('student/practice/sessions/{session}/resume',[PracticeController::class,'resume']);
        Route::get('student/practice/sessions/{session}/questions/{position}',[PracticeController::class,'question']);
        Route::put('student/practice/sessions/{session}/responses/{position}',[PracticeController::class,'save']);
        Route::post('student/practice/sessions/{session}/submit',[PracticeController::class,'submit']);
        Route::get('student/practice/sessions/{session}/result',[PracticeController::class,'result']);
        Route::get('student/practice/sessions/{session}/review/{position}',[PracticeController::class,'review']);
        Route::get('student/practice/sessions/{session}/feedback/{position}',[PracticeController::class,'feedback']);
        Route::get('student/practice/sessions/{session}/questions/{position}/media/{media}',[PracticeController::class,'media']);
        // Part 11: independent recovery verification and spaced revision (not mock scoring).
        Route::get('exams/{exam:slug}/recovery',[RecoveryRevisionController::class,'dashboard']);
        Route::get('exams/{exam:slug}/recovery/active',[RecoveryRevisionController::class,'activeSession']);
        Route::get('exams/{exam:slug}/revision/due',[RecoveryRevisionController::class,'due']);
        Route::get('exams/{exam:slug}/revision/calendar',[RecoveryRevisionController::class,'dashboard']);
        Route::post('exams/{exam:slug}/recovery/sessions',[RecoveryRevisionController::class,'start']);
        Route::get('student/recovery/history',[RecoveryRevisionController::class,'history']);
        Route::get('student/recovery/sessions/{session}',[RecoveryRevisionController::class,'state']);
        Route::get('student/recovery/sessions/{session}/questions/{position}',[RecoveryRevisionController::class,'question']);
        Route::put('student/recovery/sessions/{session}/responses/{position}',[RecoveryRevisionController::class,'save']);
        Route::post('student/recovery/sessions/{session}/submit',[RecoveryRevisionController::class,'submit']);
        Route::get('student/recovery/sessions/{session}/result',[RecoveryRevisionController::class,'result']);
        Route::get('student/recovery/sessions/{session}/review/{position}',[RecoveryRevisionController::class,'review']);
        Route::get('student/recovery/sessions/{session}/questions/{position}/media/{media}',[RecoveryRevisionController::class,'media']);
        // Part 09: Student weakness intelligence is STRICTLY scoped to authenticated student + exam.
        Route::get('exams/{exam:slug}/weakness',[StudentWeaknessController::class,'index']);
        Route::get('exams/{exam:slug}/weakness/subjects',[StudentWeaknessController::class,'subjects']);
        Route::get('exams/{exam:slug}/weakness/concepts',[StudentWeaknessController::class,'concepts']);
        Route::get('exams/{exam:slug}/weakness/concepts/{concept}',[StudentWeaknessController::class,'concept']);
        Route::get('exams/{exam:slug}/weakness/priorities',[StudentWeaknessController::class,'priorities']);
        Route::get('exams/{exam:slug}/weakness/progress',[StudentWeaknessController::class,'progress']);
        Route::get('exams/{exam:slug}/weakness/practice-input',[StudentWeaknessController::class,'practiceInput']);
        Route::post('exams/{exam:slug}/weakness/refresh',[StudentWeaknessController::class,'refresh']);
        // Part 08: result/answer release requires finished attempt and server-side policy.
        Route::get('attempts/{attempt}/result',[TestResultController::class,'show']);
        Route::get('attempts/{attempt}/result/details',[TestResultController::class,'details']);
        Route::get('attempts/{attempt}/review',[TestResultController::class,'review']);
        Route::get('attempts/{attempt}/review/{position}',[TestResultController::class,'reviewQuestion']);
        Route::get('attempts/{attempt}/review/{position}/media/{media}',[TestResultController::class,'media']);
        Route::post('attempts/{attempt}/result-disputes',[TestResultController::class,'dispute']);
        Route::get('student/results',[TestResultController::class,'myResults']);
        Route::get('student/analytics/progress',[TestResultController::class,'analytics']);
        Route::get('student/analytics/{dimension}',[TestResultController::class,'breakdownAnalytics'])
            ->whereIn('dimension',['subjects','topics','concepts','difficulty']);
        Route::get('exams/{exam:slug}/mocks/{mock}/leaderboard',[TestResultController::class,'leaderboard']);
        Route::get('attempts/{attempt}/leaderboard',[TestResultController::class,'attemptLeaderboard']);
        Route::get('attempts/{attempt}/questions/{position}/media/{media}',[TestAttemptController::class,'media']);
    });
    // Deprecated assignment-ID report route removed: reports require a student-owned session,
    // Practice or released Mock/Live Review, verified by StudentPlayerUtilityController.
    Route::prefix('admin')->middleware(['auth:sanctum','abilities:admin','account.active','throttle:admin-api'])->group(function():void {
        // Part 13 public contact inbox; never accessible to students or public visitors.
        Route::get('contact-inquiries',[PublicContactInboxController::class,'index'])->middleware('permission:support.read');
        Route::patch('contact-inquiries/{inquiry}',[PublicContactInboxController::class,'update'])->whereNumber('inquiry')->middleware('permission:support.manage');
        // Part 12: one privilege-filtered admin shell; authorization remains on every endpoint.
        Route::get('me',[AdminConsoleController::class,'me']);
        // Part 16 GSM: CRUD / imports / approvals restricted to dedicated GSM staff or superadmin.
        Route::prefix('gsm')->middleware('permission:gsm.manage')->group(function():void {
            Route::get('overview',[GsmAdminController::class,'overview']);
            Route::get('directory',[GsmAdminController::class,'directory']);
            Route::get('village-requests',[GsmAdminController::class,'villageRequests']);
            Route::post('village-requests/{id}/review',[GsmAdminController::class,'reviewVillageRequest'])->whereNumber('id');
            Route::get('lgd-review',[GsmAdminController::class,'lgdReview']);
            Route::post('districts',[GsmAdminController::class,'createDistrict']);
            Route::post('blocks',[GsmAdminController::class,'createBlock']);
            Route::post('groups',[GsmAdminController::class,'createGroup']);
            Route::post('villages',[GsmAdminController::class,'createVillage']);
            Route::patch('villages/{id}',[GsmAdminController::class,'updateVillage'])->whereNumber('id');
            Route::delete('villages/{id}',[GsmAdminController::class,'archiveVillage'])->whereNumber('id');
            Route::post('directory/import',[GsmAdminController::class,'import']);
            Route::patch('settings',[GsmAdminController::class,'settings']);
            Route::get('contributions',[GsmAdminController::class,'contributions']);
            Route::get('contributions/{id}/photo',[GsmAdminController::class,'contributionPhoto'])->whereUuid('id');
            Route::get('drafts',[GsmAdminController::class,'drafts']);
            Route::get('drafts/{id}/photo',[GsmAdminController::class,'draftPhoto'])->whereUuid('id');
            Route::get('student-address-changes',[GsmAdminController::class,'addressChanges']);
            Route::get('student-addresses',[GsmAdminController::class,'studentAddresses']);
            Route::post('student-address-changes/{id}/review',[GsmAdminController::class,'decideChange'])->whereNumber('id');
            Route::post('students/{user}/address-verification',[GsmAdminController::class,'verifyStudent'])->whereNumber('user');
            Route::post('campaign/activate',[GsmAdminController::class,'activateCampaign']);
        });
        Route::get('billing/overview',[AdminBillingController::class,'overview'])->middleware('permission:billing.read');
        Route::get('billing/plans',[AdminBillingController::class,'plans'])->middleware('permission:billing.read');
        Route::post('billing/plans',[AdminBillingController::class,'createPlan'])->middleware('permission:billing.manage');
        Route::patch('billing/plans/{slug}',[AdminBillingController::class,'updatePlan'])->middleware('permission:billing.manage');
        Route::post('billing/plans/{slug}/archive',[AdminBillingController::class,'archivePlan'])->middleware('permission:billing.manage');
        Route::delete('billing/plans/{slug}',[AdminBillingController::class,'deletePlan'])->middleware('permission:billing.manage');
        Route::get('billing/policy',[AdminBillingController::class,'policy'])->middleware('permission:billing.read');
        Route::patch('billing/policy',[AdminBillingController::class,'updatePolicy'])->middleware('permission:billing.manage');
        Route::get('billing/purchases',[AdminBillingController::class,'purchases'])->middleware('permission:billing.read');
        Route::get('billing/orders',[AdminBillingController::class,'orders'])->middleware('permission:billing.read');
        Route::get('billing/events',[AdminBillingController::class,'events'])->middleware('permission:billing.read');
        Route::get('navigation',[AdminConsoleController::class,'navigation']);
        // VDAE SDUI-03: dedicated app-design permissions, never inherited from website CMS.
        Route::prefix('dynamic-app')->group(function():void {
            // VDAE SDUI-04: 28-screen Studio catalog and isolated staged design drafts.
            Route::get('builder/catalog',[DynamicAppBuilderController::class,'catalog'])->middleware('permission:dynamic_app.read');
            Route::get('builder/templates',[DynamicAppBuilderController::class,'templates'])->middleware('permission:dynamic_app.read');
            Route::get('builder/media',[DynamicAppMediaController::class,'index'])->middleware('permission:dynamic_app.read');
            Route::post('builder/media',[DynamicAppMediaController::class,'upload'])->middleware('permission:dynamic_app.manage');
            Route::get('builder/media/{asset}/image',[DynamicAppMediaController::class,'image'])->whereNumber('asset')->middleware('permission:dynamic_app.read');
            Route::delete('builder/media/{asset}',[DynamicAppMediaController::class,'archive'])->whereNumber('asset')->middleware('permission:dynamic_app.manage');
            Route::post('builder/templates',[DynamicAppBuilderController::class,'createTemplate'])->middleware('permission:dynamic_app.manage');
            Route::delete('builder/templates/{template}',[DynamicAppBuilderController::class,'archiveTemplate'])->whereNumber('template')->middleware('permission:dynamic_app.manage');
            Route::get('builder/globals/{kind}',[DynamicAppBuilderController::class,'global'])->where('kind','theme|navigation')->middleware('permission:dynamic_app.read');
            Route::put('builder/globals/{kind}/draft',[DynamicAppBuilderController::class,'saveGlobal'])->where('kind','theme|navigation')->middleware('permission:dynamic_app.manage');
            // SDUI-06: separate publish permission; one immutable bundle for approved screen-shell presentation.
            Route::get('builder/presentations/releases',[DynamicAppPresentationController::class,'history'])->middleware('permission:dynamic_app.read');
            Route::post('builder/presentations/rollback',[DynamicAppPresentationController::class,'rollback'])->middleware('permission:dynamic_app.publish');
            Route::get('builder/presentations/{screen}',[DynamicAppPresentationController::class,'show'])->where('screen','[A-Z_]+')->middleware('permission:dynamic_app.read');
            Route::post('builder/presentations/{screen}/validate',[DynamicAppPresentationController::class,'validateDraft'])->where('screen','[A-Z_]+')->middleware('permission:dynamic_app.manage');
            Route::post('builder/presentations/{screen}/publish',[DynamicAppPresentationController::class,'publish'])->where('screen','[A-Z_]+')->middleware('permission:dynamic_app.publish');
            Route::get('builder/screens/{screen}',[DynamicAppBuilderController::class,'show'])->where('screen','[A-Z_]+')->middleware('permission:dynamic_app.read');
            Route::get('builder/screens/{screen}/revisions/{revision}',[DynamicAppBuilderController::class,'revision'])->where('screen','[A-Z_]+')->whereNumber('revision')->middleware('permission:dynamic_app.read');
            Route::put('builder/screens/{screen}/draft',[DynamicAppBuilderController::class,'save'])->where('screen','[A-Z_]+')->middleware('permission:dynamic_app.manage');
            Route::get('screens/HOME/revisions/{revision}',[DynamicAppController::class,'revision'])->whereNumber('revision')->middleware('permission:dynamic_app.read');
            Route::get('screens',[DynamicAppController::class,'index'])->middleware('permission:dynamic_app.read');
            Route::get('screens/{screen}',[DynamicAppController::class,'show'])->where('screen','HOME')->middleware('permission:dynamic_app.read');
            Route::put('screens/{screen}/draft',[DynamicAppController::class,'draft'])->where('screen','HOME')->middleware('permission:dynamic_app.manage');
            Route::post('validate',[DynamicAppController::class,'validateDocument'])->middleware('permission:dynamic_app.manage');
            Route::get('releases',[DynamicAppController::class,'releases'])->middleware('permission:dynamic_app.read');
            Route::get('diagnostics',[DynamicAppController::class,'diagnostics'])->middleware('permission:dynamic_app.read');
            Route::post('preview/issue',[DynamicAppPreviewIssueController::class,'issue'])->middleware('permission:dynamic_app.manage');
            Route::post('publish',[DynamicAppController::class,'publish'])->middleware('permission:dynamic_app.publish');
            Route::post('rollback',[DynamicAppController::class,'rollback'])->middleware('permission:dynamic_app.publish');
        });
        Route::get('website-cms',[WebsiteCmsController::class,'index'])->middleware('permission:content.read');
        Route::put('website-cms/draft',[WebsiteCmsController::class,'save'])->middleware('permission:content.manage');
        Route::post('website-cms/publish',[WebsiteCmsController::class,'publish'])->middleware('permission:content.manage');
        Route::post('website-cms/schedule',[WebsiteCmsController::class,'schedule'])->middleware('permission:content.manage');
        Route::post('website-cms/cancel-schedule',[WebsiteCmsController::class,'cancelSchedule'])->middleware('permission:content.manage');
        Route::post('website-cms/restore',[WebsiteCmsController::class,'restore'])->middleware('permission:content.manage');
        Route::get('website-cms/media',[WebsiteCmsController::class,'media'])->middleware('permission:content.read');
        Route::post('website-cms/media',[WebsiteCmsController::class,'upload'])->middleware('permission:content.manage');
        Route::delete('website-cms/media/{media}',[WebsiteCmsController::class,'archive'])->whereNumber('media')->middleware('permission:content.manage');
        Route::get('website-branding',[WebsiteBrandingController::class,'index'])->middleware('permission:settings.read');
        Route::put('website-branding/draft',[WebsiteBrandingController::class,'draft'])->middleware('permission:settings.write');
        Route::post('website-branding/publish',[WebsiteBrandingController::class,'publish'])->middleware('permission:settings.write');
        Route::post('website-branding/restore',[WebsiteBrandingController::class,'restore'])->middleware('permission:settings.write');
        Route::post('website-branding/upload',[WebsiteBrandingController::class,'upload'])->middleware('permission:settings.write');
        Route::get('dashboard',[AdminConsoleController::class,'dashboard'])->middleware('permission:dashboard.read');
        Route::get('operations/overview',[AdminConsoleController::class,'operations'])->middleware('permission:system.read');
        Route::get('staff',[AdminStaffController::class,'staff'])->middleware('permission:staff.manage');
        Route::get('roles',[AdminStaffController::class,'roles'])->middleware('permission:staff.manage');
        Route::post('roles',[AdminStaffController::class,'createRole'])->middleware('permission:staff.manage');
        Route::put('roles/{role}',[AdminStaffController::class,'updateRole'])->middleware('permission:staff.manage');
        Route::put('staff/{user}/roles',[AdminStaffController::class,'assign'])->middleware('permission:staff.manage');
        Route::get('support/tickets',[AdminSupportController::class,'index'])->middleware('permission:support.read');
        Route::get('support/tickets/{ticket}',[AdminSupportController::class,'show'])->middleware('permission:support.read');
        Route::post('support/tickets',[AdminSupportController::class,'create'])->middleware('permission:support.manage');
        Route::patch('support/tickets/{ticket}',[AdminSupportController::class,'update'])->middleware('permission:support.manage');
        Route::get('content',[AdminContentController::class,'index'])->middleware('permission:content.read');
        Route::get('content/{content}',[AdminContentController::class,'show'])->middleware('permission:content.read');
        Route::post('content',[AdminContentController::class,'create'])->middleware('permission:content.manage');
        Route::patch('content/{content}',[AdminContentController::class,'update'])->middleware('permission:content.manage');
        Route::post('content/{content}/publish',[AdminContentController::class,'publish'])->middleware('permission:content.manage');
        // Admin notices are INTERNAL only. No WhatsApp/SMS delivery is claimed here.
        Route::get('notices',[AdminNoticeController::class,'index'])->middleware('permission:communications.read');
        Route::post('notices',[AdminNoticeController::class,'create'])->middleware('permission:communications.manage');
        Route::patch('notices/{notice}',[AdminNoticeController::class,'update'])->middleware('permission:communications.manage');

        Route::controller(ExamManagementController::class)->group(function():void {
            Route::get('exams/admin-summary',[ExamSyllabusAdminController::class,'summary'])->middleware('permission:exams.read');
            Route::get('exams/{exam:slug}/readiness',[ExamSyllabusAdminController::class,'readiness'])->middleware('permission:exams.read');
            Route::post('exams/{exam:slug}/taxonomy-imports',[TaxonomyImportController::class,'stage'])->middleware('permission:exams.manage');
            Route::get('exams/{exam:slug}/taxonomy-imports/{batch}',[TaxonomyImportController::class,'show'])->whereNumber('batch')->middleware('permission:exams.read');
            Route::post('exams/{exam:slug}/taxonomy-imports/{batch}/commit',[TaxonomyImportController::class,'commit'])->whereNumber('batch')->middleware('permission:exams.manage');
            Route::get('exams/{exam:slug}/dependencies',[ExamSyllabusAdminController::class,'dependencies'])->middleware('permission:exams.read');
            Route::post('exams/{exam:slug}/apply-fixed-difficulty',[ExamSyllabusAdminController::class,'applyDifficulty'])->middleware('permission:exams.manage');
            Route::get('exams','index')->middleware('permission:exams.read');
            Route::post('exams','store')->middleware('permission:exams.manage');
            Route::get('exams/{exam:slug}','show')->middleware('permission:exams.read');
            Route::patch('exams/{exam:slug}','update')->middleware('permission:exams.manage');
            Route::post('exams/{exam:slug}/archive','archive')->middleware('permission:exams.manage');
            Route::get('exams/{exam:slug}/working','working')->middleware('permission:exams.read');
            Route::post('exams/{exam:slug}/publish','publish')->middleware('permission:exams.manage');
            Route::get('exams/{exam:slug}/versions','versions')->middleware('permission:exams.read');
            Route::get('exams/{exam:slug}/versions/{version}','version')->middleware('permission:exams.read');
            Route::get('subject-catalog','catalog')->middleware('permission:exams.read');
            Route::post('subject-catalog','addCatalog')->middleware('permission:exams.manage');
            Route::get('exams/{exam:slug}/prerequisites','prerequisites')->middleware('permission:exams.read');
            Route::post('exams/{exam:slug}/prerequisites','addPrerequisite')->middleware('permission:exams.manage');
            Route::delete('exams/{exam:slug}/prerequisites/{id}','removePrerequisite')->middleware('permission:exams.manage');
        });
        Route::controller(TaxonomyController::class)->group(function():void {
            Route::get('exams/{exam:slug}/taxonomy/{level}','index')->middleware('permission:exams.read');
            Route::post('exams/{exam:slug}/taxonomy/{level}','store')->middleware('permission:exams.manage');
            Route::patch('exams/{exam:slug}/taxonomy/{level}/{id}','update')->middleware('permission:exams.manage');
            Route::delete('exams/{exam:slug}/taxonomy/{level}/{id}','destroy')->middleware('permission:exams.manage');
        });
        // Part 07: read-only operations monitor. No endpoint permits editing student answers.
        Route::get('attempts',[TestAttemptMonitorController::class,'index'])->middleware('permission:tests.read');
        Route::get('attempts/{attempt}',[TestAttemptMonitorController::class,'show'])->middleware('permission:tests.read');
        // Part 10: permissioned practice settings and aggregated monitoring.
        Route::get('practice/overview',[PracticeManagementController::class,'overview'])->middleware('permission:learning.read');
        Route::get('practice/sessions',[PracticeManagementController::class,'sessions'])->middleware('permission:learning.read');
        Route::get('practice/rules',[PracticeManagementController::class,'rules'])->middleware('permission:learning.read');
        Route::get('practice/rules/schema',[PracticeManagementController::class,'ruleSchema'])->middleware('permission:learning.read');
        Route::post('practice/rules/draft',[PracticeManagementController::class,'draft'])->middleware('permission:learning.manage');
        Route::patch('practice/rules/{version}/draft',[PracticeManagementController::class,'updateDraft'])->whereNumber('version')->middleware('permission:learning.manage');
        Route::delete('practice/rules/{version}/draft',[PracticeManagementController::class,'discardDraft'])->whereNumber('version')->middleware('permission:learning.manage');
        Route::post('practice/rules/{version}/publish',[PracticeManagementController::class,'publish'])->middleware('permission:learning.manage');
        Route::post('practice/expire',[PracticeManagementController::class,'expire'])->middleware('permission:learning.manage');
        // Part 11: versioned Recovery/Revision rules, quality monitoring and expiration.
        Route::get('recovery/overview',[RecoveryManagementController::class,'overview'])->middleware('permission:learning.read');
        Route::get('recovery/sessions',[RecoveryManagementController::class,'sessions'])->middleware('permission:learning.read');
        Route::get('recovery/events',[RecoveryManagementController::class,'events'])->middleware('permission:learning.read');
        Route::get('recovery/rules',[RecoveryManagementController::class,'versions'])->middleware('permission:learning.read');
        Route::get('recovery/rules/schema',[RecoveryManagementController::class,'ruleSchema'])->middleware('permission:learning.read');
        Route::post('recovery/rules/draft',[RecoveryManagementController::class,'draft'])->middleware('permission:learning.manage');
        Route::patch('recovery/rules/{version}/draft',[RecoveryManagementController::class,'updateDraft'])->whereNumber('version')->middleware('permission:learning.manage');
        Route::delete('recovery/rules/{version}/draft',[RecoveryManagementController::class,'discardDraft'])->whereNumber('version')->middleware('permission:learning.manage');
        Route::post('recovery/rules/{version}/publish',[RecoveryManagementController::class,'publish'])->middleware('permission:learning.manage');
        Route::post('recovery/expire',[RecoveryManagementController::class,'expire'])->middleware('permission:learning.manage');
        // Part 09: versioned rules and private per-student recomputation.
        Route::get('weakness/overview',[WeaknessManagementController::class,'overview'])->middleware('permission:learning.read');
        Route::get('weakness/quality',[WeaknessManagementController::class,'quality'])->middleware('permission:learning.read');
        Route::get('weakness/rules',[WeaknessManagementController::class,'rules'])->middleware('permission:learning.read');
        Route::get('weakness/rules/schema',[WeaknessManagementController::class,'ruleSchema'])->middleware('permission:learning.read');
        Route::post('weakness/rules/draft',[WeaknessManagementController::class,'draft'])->middleware('permission:learning.manage');
        Route::patch('weakness/rules/{version}/draft',[WeaknessManagementController::class,'updateDraft'])->whereNumber('version')->middleware('permission:learning.manage');
        Route::delete('weakness/rules/{version}/draft',[WeaknessManagementController::class,'discardDraft'])->whereNumber('version')->middleware('permission:learning.manage');
        Route::post('weakness/rules/{version}/publish',[WeaknessManagementController::class,'publish'])->whereNumber('version')->middleware('permission:learning.manage');
        Route::get('weakness/jobs',[WeaknessManagementController::class,'jobs'])->middleware('permission:learning.read');
        Route::get('weakness/users/{user}/exams/{exam:slug}',[WeaknessManagementController::class,'report'])->whereNumber('user')->middleware('permission:learning.read');
        Route::post('weakness/recompute',[WeaknessManagementController::class,'recompute'])->middleware('permission:learning.manage');
        // Part 08: score corrections preserve historical revisions; no direct answer editing.
        Route::get('results',[TestResultManagementController::class,'index'])->middleware('permission:results.read');
        Route::get('results/{result}',[TestResultManagementController::class,'show'])->middleware('permission:results.read');
        Route::get('results/{result}/audit',[TestResultManagementController::class,'audit'])->middleware('permission:results.read');
        Route::get('results/{result}/integrity',[TestResultManagementController::class,'integrity'])->middleware('permission:results.read');
        Route::post('results/{result}/recalculate',[TestResultManagementController::class,'recalculate'])->middleware('permission:results.correct');
        Route::post('result-papers/{version}/correct-key',[TestResultManagementController::class,'correctPaper'])->middleware('permission:results.correct');
        Route::get('result-papers/{version}/correction-status',[TestResultManagementController::class,'correctionStatus'])->middleware('permission:results.read');
        Route::post('result-papers/{version}/process-correction',[TestResultManagementController::class,'processCorrection'])->middleware('permission:results.correct');
        Route::get('result-releases/{version}',[TestResultManagementController::class,'releaseStatus'])->middleware('permission:results.read');
        Route::put('result-releases/{version}',[TestResultManagementController::class,'release'])->middleware('permission:results.release');
        Route::post('leaderboards/{version}/publish',[TestResultManagementController::class,'publishLeaderboard'])->middleware('permission:results.release');
        Route::get('result-disputes',[TestResultManagementController::class,'disputes'])->middleware('permission:results.read');
        Route::patch('result-disputes/{dispute}',[TestResultManagementController::class,'resolveDispute'])->middleware('permission:results.correct');
        // Part 06: immutable exam-scoped mock papers. Part 07 student routes are above.
        Route::get('exams/{exam:slug}/mocks',[MockManagementController::class,'index'])->middleware('permission:tests.read');
        Route::post('exams/{exam:slug}/mocks',[MockManagementController::class,'store'])->middleware('permission:tests.manage');
        Route::get('exams/{exam:slug}/mocks/{mock}',[MockManagementController::class,'show'])->middleware('permission:tests.read');
        Route::put('exams/{exam:slug}/mocks/{mock}/blueprint',[MockManagementController::class,'configure'])->middleware('permission:tests.manage');
        Route::post('exams/{exam:slug}/mocks/{mock}/validate',[MockManagementController::class,'validatePaper'])->middleware('permission:tests.manage');
        Route::post('exams/{exam:slug}/mocks/{mock}/publish',[MockManagementController::class,'publish'])->middleware('permission:tests.manage');
        Route::post('exams/{exam:slug}/mocks/{mock}/clone',[MockManagementController::class,'cloneMock'])->middleware('permission:tests.manage');
        Route::delete('exams/{exam:slug}/mocks/{mock}',[MockManagementController::class,'destroy'])->middleware('permission:tests.manage');
        Route::post('exams/{exam:slug}/mocks/{mock}/restore',[MockManagementController::class,'restore'])->middleware('permission:tests.manage');
        Route::post('exams/{exam:slug}/mocks/{mock}/archive',[MockManagementController::class,'archive'])->middleware('permission:tests.manage');
        Route::get('exams/{exam:slug}/mocks/{mock}/versions',[MockManagementController::class,'versions'])->middleware('permission:tests.read');
        Route::get('exams/{exam:slug}/mocks/{mock}/versions/{version}/paper',[MockManagementController::class,'versionPaper'])->middleware('permission:tests.read');
        Route::get('exams/{exam:slug}/mocks/{mock}/versions/{version}/integrity',[MockManagementController::class,'integrity'])->middleware('permission:tests.read');
        Route::post('exams/{exam:slug}/mocks/{mock}/schedule',[MockManagementController::class,'schedule'])->middleware('permission:tests.manage');
        Route::put('exams/{exam:slug}/mocks/{mock}/reschedule',[MockManagementController::class,'reschedule'])->middleware('permission:tests.manage');
        Route::post('exams/{exam:slug}/mocks/{mock}/cancel',[MockManagementController::class,'cancel'])->middleware('permission:tests.manage');
        Route::get('exams/{exam:slug}/mocks/{mock}/events',[MockManagementController::class,'events'])->middleware('permission:tests.read');
        // PYQ/Expert fixed-paper workspace. All mutations are exam/mock/session scoped.
        Route::get('exams/{exam:slug}/mocks/{mock}/fixed-sessions',[FixedPaperWorkspaceController::class,'history'])->middleware('permission:tests.read');
        Route::post('exams/{exam:slug}/mocks/{mock}/fixed-sessions',[FixedPaperWorkspaceController::class,'stage'])->middleware(['permission:tests.manage','permission:questions.import']);
        Route::get('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}',[FixedPaperWorkspaceController::class,'show'])->middleware('permission:tests.read');
        Route::get('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/picker',[FixedPaperWorkspaceController::class,'picker'])->middleware('permission:tests.read');
        Route::put('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/items/{item}',[FixedPaperWorkspaceController::class,'edit'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/items',[FixedPaperWorkspaceController::class,'add'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/link',[FixedPaperWorkspaceController::class,'link'])->middleware('permission:questions.import');
        Route::delete('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/items/{item}',[FixedPaperWorkspaceController::class,'remove'])->middleware('permission:questions.import');
        Route::put('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/reorder',[FixedPaperWorkspaceController::class,'reorder'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/import',[FixedPaperWorkspaceController::class,'import'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/verify',[FixedPaperWorkspaceController::class,'verify'])->middleware('permission:questions.review');
        Route::post('exams/{exam:slug}/mocks/{mock}/fixed-sessions/{session}/apply',[FixedPaperWorkspaceController::class,'apply'])->middleware('permission:tests.manage');
        // Part 05: All question operations are scoped to a concrete exam.
        Route::get('exams/{exam:slug}/approved-question-pool',[QuestionPoolController::class,'index'])->middleware('permission:questions.read');
        Route::get('exams/{exam:slug}/question-patterns',[QuestionPatternController::class,'index'])->middleware('permission:questions.read');
        Route::post('exams/{exam:slug}/question-patterns',[QuestionPatternController::class,'store'])->middleware('permission:questions.manage');
        Route::post('exams/{exam:slug}/question-patterns/{version}/publish',[QuestionPatternController::class,'publish'])->middleware('permission:questions.review');
        Route::delete('exams/{exam:slug}/question-patterns/{version}',[QuestionPatternController::class,'discard'])->middleware('permission:questions.manage');
        Route::get('exams/{exam:slug}/questions',[QuestionBankController::class,'index'])->middleware('permission:questions.read');
        Route::post('exams/{exam:slug}/questions',[QuestionBankController::class,'store'])->middleware('permission:questions.manage');
        Route::get('exams/{exam:slug}/questions/{assignment}',[QuestionBankController::class,'show'])->middleware('permission:questions.read');
        Route::put('exams/{exam:slug}/questions/{assignment}/revision',[QuestionBankController::class,'revise'])->middleware('permission:questions.manage');
        Route::patch('exams/{exam:slug}/questions/{assignment}/mapping',[QuestionBankController::class,'reviseMapping'])->middleware('permission:questions.manage');
        Route::post('exams/{exam:slug}/questions/{assignment}/submit',[QuestionBankController::class,'submit'])->middleware('permission:questions.manage');
        Route::post('exams/{exam:slug}/questions/{assignment}/review',[QuestionBankController::class,'review'])->middleware('permission:questions.review');
        Route::post('exams/{exam:slug}/questions/{assignment}/share',[QuestionBankController::class,'share'])->middleware('permission:questions.manage');
        Route::post('exams/{exam:slug}/questions/{assignment}/archive',[QuestionBankController::class,'archive'])->middleware('permission:questions.review');
        Route::post('exams/{exam:slug}/question-imports',[QuestionImportController::class,'stage'])->middleware('permission:questions.import');
        Route::get('exams/{exam:slug}/question-imports/{batch}',[QuestionImportController::class,'show'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/question-imports/{batch}/commit',[QuestionImportController::class,'commit'])->middleware('permission:questions.import');
        // Central canonical import: upload once, resolve taxonomy, share drafts to many exams.
        Route::get('exams/{exam:slug}/central-question-imports',[CentralQuestionImportController::class,'batches'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/central-question-imports',[CentralQuestionImportController::class,'stage'])->middleware('permission:questions.import');
        Route::get('exams/{exam:slug}/central-question-imports/template',[CentralQuestionImportController::class,'template'])->middleware('permission:questions.import');
        Route::get('exams/{exam:slug}/central-question-imports/{batch}',[CentralQuestionImportController::class,'show'])->middleware('permission:questions.import');
        Route::get('exams/{exam:slug}/central-question-imports/{batch}/summary',[CentralQuestionImportController::class,'summary'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/central-question-imports/{batch}/resume-stage',[CentralQuestionImportController::class,'resumeStaging'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/central-question-imports/{batch}/recheck-invalid',[CentralQuestionImportController::class,'recheckInvalid'])->middleware('permission:questions.import');
        Route::get('exams/{exam:slug}/central-question-imports/{batch}/errors.csv',[CentralQuestionImportController::class,'errorsCsv'])->middleware('permission:questions.import');
        Route::put('exams/{exam:slug}/central-question-imports/{batch}/rows/{row}',[CentralQuestionImportController::class,'edit'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/central-question-imports/{batch}/rows/{row}/skip',[CentralQuestionImportController::class,'skip'])->middleware('permission:questions.import');
        Route::post('exams/{exam:slug}/central-question-imports/{batch}/commit',[CentralQuestionImportController::class,'commit'])->middleware('permission:questions.import');
        Route::get('exams/{exam:slug}/question-reports',[QuestionReportController::class,'reports'])->middleware('permission:questions.review');
        Route::patch('exams/{exam:slug}/question-reports/{report}',[QuestionReportController::class,'resolve'])->middleware('permission:questions.review');
        Route::get('system/readiness',ReadinessController::class)->middleware('permission:system.read');
        // Phase 8: provider credentials and controlled diagnostics; no credentials leave the server.
        Route::get('integrations',[IntegrationSettingsController::class,'index'])->middleware('permission:settings.read');
        Route::get('integrations/activity',[IntegrationSettingsController::class,'activity'])->middleware('permission:settings.read');
        Route::get('integrations/webhook-events',[IntegrationSettingsController::class,'webhookEvents'])->middleware('permission:settings.read');
        Route::get('integrations/onesignal/history',[IntegrationSettingsController::class,'pushHistory'])->middleware('permission:settings.read');
        Route::post('integrations/onesignal/send',[IntegrationSettingsController::class,'sendPush'])
            ->middleware(['permission:integrations.manage','throttle:5,1']);
        Route::put('integrations/settings/{namespace}/{key}',[IntegrationSettingsController::class,'save'])
            ->middleware('permission:integrations.manage');
        Route::post('integrations/smtp/test',[IntegrationSettingsController::class,'sendTestEmail'])
            ->middleware(['permission:integrations.manage','throttle:3,1']);
        Route::post('integrations/cashfree/test',[IntegrationSettingsController::class,'checkCashfree'])
            ->middleware(['permission:integrations.manage','throttle:5,1']);
        Route::post('integrations/cashfree/verify-signature',[IntegrationSettingsController::class,'checkWebhookSignature'])
            ->middleware(['permission:integrations.manage','throttle:10,1']);
        Route::post('integrations/whatsapp/test',[IntegrationSettingsController::class,'sendTestWhatsApp'])
            ->middleware(['permission:integrations.manage','throttle:2,1']);
        Route::post('integrations/whatsapp/otp-test',[IntegrationSettingsController::class,'sendTestOtpTemplate'])
            ->middleware(['permission:integrations.manage','throttle:2,1']);
        Route::get('integrations/whatsapp/delivery',[IntegrationSettingsController::class,'whatsappDelivery'])
            ->middleware(['permission:integrations.manage','throttle:15,1']);
        Route::post('integrations/webhook-events/{event}/retry',[IntegrationSettingsController::class,'retryWebhook'])
            ->whereNumber('event')->middleware(['permission:integrations.manage','throttle:5,1']);
        Route::get('settings',[SettingsController::class,'index'])->middleware('permission:settings.read');
        Route::put('settings/{namespace}/{key}',[SettingsController::class,'update'])->middleware('permission:settings.write');
        Route::get('audit-logs',[AuditController::class,'index'])->middleware('permission:audit.read');
        Route::get('auth/otp-logs',[AuthAuditController::class,'index'])->middleware('permission:audit.read');
        Route::get('auth/msg91/status',[AuthAuditController::class,'providerStatus'])->middleware('permission:settings.read');
        // Student 360: section permissions enforced again inside StudentInsightController.
        Route::get('student-management/dashboard',[StudentDirectoryController::class,'overview'])->middleware('permission:users.read');
        Route::get('student-management/directory',[StudentDirectoryController::class,'directory'])->middleware('permission:users.read');
        Route::get('student-management/exams',[StudentDirectoryController::class,'exams'])->middleware('permission:users.read');
        Route::get('student-management/districts',[StudentDirectoryController::class,'districts'])->middleware('permission:users.read');
        Route::get('student-management/saved-views',[StudentDirectoryController::class,'savedViews'])->middleware('permission:users.read');
        Route::post('student-management/saved-views',[StudentDirectoryController::class,'saveView'])->middleware('permission:users.read');
        Route::delete('student-management/saved-views/{view}',[StudentDirectoryController::class,'deleteView'])->whereNumber('view')->middleware('permission:users.read');
        Route::post('student-management/export',[StudentDirectoryController::class,'export'])->middleware('permission:users.export');
        Route::get('student-management/deletions',[StudentInsightController::class,'deletionQueue'])->middleware('permission:users.privacy.review');
        Route::post('student-management/deletions/{deletion}/review',[StudentInsightController::class,'reviewDeletion'])->whereNumber('deletion')->middleware('permission:users.privacy.review');
        Route::get('students/{user}/360',[StudentInsightController::class,'profile'])->whereNumber('user')->middleware('permission:users.read');
        Route::get('students/{user}/360/{section}',[StudentInsightController::class,'section'])->whereNumber('user')->whereIn('section',['exams','mocks','weakness','coverage','practice','recovery','billing','gsm','security','support','privacy','audit'])->middleware('permission:users.read');
        Route::post('students/{user}/private-notes',[StudentInsightController::class,'addNote'])->whereNumber('user')->middleware('permission:users.notes.manage');
        Route::get('students',[StudentAccountController::class,'index'])->middleware('permission:users.read');
        Route::get('students/{user}',[StudentAccountController::class,'show'])->middleware('permission:users.read');
        Route::patch('students/{user}/status',[StudentAccountController::class,'updateStatus'])->middleware('permission:users.manage');
        Route::post('students/{user}/revoke-sessions',[StudentAccountController::class,'revokeSessions'])->middleware('permission:users.manage');
        Route::post('students/{user}/premium-grant',[StudentAccountController::class,'grantPremium'])->middleware('permission:users.premium.manage');
        Route::post('students/{user}/premium-revoke',[StudentAccountController::class,'revokePremium'])->middleware('permission:users.premium.manage');
        Route::post('media',[MediaController::class,'store'])->middleware('permission:media.manage');
        Route::get('media/{media}/download',[MediaController::class,'download'])->middleware('permission:media.manage');
    });
});

// SDUI-03: anonymous, CDN-cacheable PUBLIC config only; no admin drafts or user entitlements.
Route::prefix('v2/app')->middleware('throttle:student-api')->group(function():void {
    // Random, one-time preview code in POST body; never CDN-cache a draft.
    Route::post('preview/redeem',[DynamicAppPreviewRedemptionController::class,'redeem']);
    Route::get('bootstrap',[DynamicAppPublicController::class,'bootstrap']);
    Route::get('manifest',[DynamicAppPublicController::class,'manifest']);
    Route::get('screens/{screen}',[DynamicAppPublicController::class,'screen'])->where('screen','HOME');
    Route::get('presentations/manifest',[DynamicAppPresentationsController::class,'manifest']);
    Route::get('presentations/bundle',[DynamicAppPresentationsController::class,'bundle']);
    Route::get('presentations/assets/{asset}/{sha}',[DynamicAppPresentationsController::class,'asset'])->whereNumber('asset')->where('sha','[a-f0-9]{64}');
    Route::get('themes/current',[DynamicAppPublicController::class,'theme']);
});

// Vertex Connect isolated module
require __DIR__.'/vertex-connect.php';
