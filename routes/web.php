<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\CommunityController as AdminCommunityController;
use App\Http\Controllers\Admin\ExamController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\ReferralController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StudentController;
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

    Route::get('/questions', [QuestionController::class, 'index'])->name('questions.index');
    Route::post('/questions', [QuestionController::class, 'store'])->name('questions.store');

    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/{user}', [StudentController::class, 'show'])->name('students.show');
    Route::put('/students/{user}', [StudentController::class, 'update'])->name('students.update');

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
