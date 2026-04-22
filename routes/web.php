<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\CommunityController as AdminCommunityController;
use App\Http\Controllers\Admin\ExamController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\QuestionImportController;
use App\Http\Controllers\Admin\ReferralController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\MockManagerController;
use App\Http\Controllers\Admin\TopicController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Student\StudentShellController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        return request()->user()?->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('student.app');
    })->name('dashboard');

    Route::get('/app/{any?}', StudentShellController::class)
        ->where('any', '.*')
        ->name('student.app');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('/exams', [ExamController::class, 'index'])->name('exams.index');
    Route::post('/exams', [ExamController::class, 'store'])->name('exams.store');
    Route::put('/exams/{exam}', [ExamController::class, 'update'])->name('exams.update');
    Route::delete('/exams/{exam}', [ExamController::class, 'destroy'])->name('exams.destroy');
    Route::post('/exams/{exam}/subjects', [ExamController::class, 'storeSubject'])->name('exams.subjects.store');
    Route::put('/subjects/{subject}', [ExamController::class, 'updateSubject'])->name('subjects.update');
    Route::delete('/subjects/{subject}', [ExamController::class, 'destroySubject'])->name('subjects.destroy');
    Route::get('/topics', [TopicController::class, 'index'])->name('topics.index');
    Route::post('/topics', [TopicController::class, 'store'])->name('topics.store');
    Route::post('/topics/bulk', [TopicController::class, 'bulk'])->name('topics.bulk');
    Route::post('/subjects/{subject}/topics', [TopicController::class, 'storeForSubject'])->name('subjects.topics.store');
    Route::put('/topics/{topic}', [TopicController::class, 'update'])->name('topics.update');
    Route::delete('/topics/{topic}', [TopicController::class, 'destroy'])->name('topics.destroy');

    Route::get('/questions', [QuestionController::class, 'index'])->name('questions.index');
    Route::post('/questions', [QuestionController::class, 'store'])->name('questions.store');
    Route::put('/questions/{question}', [QuestionController::class, 'update'])->name('questions.update');
    Route::delete('/questions/{question}', [QuestionController::class, 'destroy'])->name('questions.destroy');
    Route::post('/questions/bulk-status', [QuestionController::class, 'bulkStatus'])->name('questions.bulk-status');
    Route::get('/questions/export', [QuestionController::class, 'export'])->name('questions.export');
    Route::get('/mocks', [MockManagerController::class, 'index'])->name('mocks.index');
    Route::get('/mocks/create', [MockManagerController::class, 'create'])->name('mocks.create');
    Route::post('/mocks', [MockManagerController::class, 'store'])->name('mocks.store');
    Route::get('/mocks/{mockTest}/edit', [MockManagerController::class, 'edit'])->name('mocks.edit');
    Route::put('/mocks/{mockTest}', [MockManagerController::class, 'update'])->name('mocks.update');
    Route::post('/mocks/{mockTest}/duplicate', [MockManagerController::class, 'duplicate'])->name('mocks.duplicate');
    Route::post('/mocks/{mockTest}/status', [MockManagerController::class, 'status'])->name('mocks.status');
    Route::get('/question-imports', [QuestionImportController::class, 'index'])->name('question-imports.index');
    Route::post('/question-imports/preview', [QuestionImportController::class, 'preview'])->name('question-imports.preview');
    Route::post('/question-imports/{questionImportBatch}/commit', [QuestionImportController::class, 'commit'])->name('question-imports.commit');

    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/{user}', [StudentController::class, 'show'])->name('students.show');
    Route::put('/students/{user}', [StudentController::class, 'update'])->name('students.update');

    Route::get('/settings/weakness-system', [SettingsController::class, 'weaknessSystem'])->name('settings.weakness-system');
    Route::get('/community', [AdminCommunityController::class, 'index'])->name('community.index');
    Route::post('/community', [AdminCommunityController::class, 'store'])->name('community.store');
    Route::post('/community/{doubt}/pin', [AdminCommunityController::class, 'pin'])->name('community.pin');
    Route::delete('/community/{doubt}', [AdminCommunityController::class, 'destroy'])->name('community.destroy');
    Route::delete('/community/replies/{doubtReply}', [AdminCommunityController::class, 'destroyReply'])->name('community.replies.destroy');
    Route::put('/community/users/{user}', [AdminCommunityController::class, 'toggleUser'])->name('community.users.toggle');

    Route::get('/pricing', [PricingController::class, 'index'])->name('pricing.index');
    Route::post('/pricing', [PricingController::class, 'store'])->name('pricing.store');

    Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals.index');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings/rules/{planAccessRule}', [SettingsController::class, 'updateRule'])->name('settings.rules.update');
});

require __DIR__.'/auth.php';
