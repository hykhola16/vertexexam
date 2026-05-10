<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Models\PracticeSession;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\TaxonomyMockAttempt;
use App\Models\User;
use Illuminate\Contracts\View\View;

class AdminDashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'stats' => [
                'students' => User::query()->where('role', 'student')->count(),
                'active_users' => User::query()->where('role', 'student')->where('status', 'active')->count(),
                'trial_users' => User::query()->where('role', 'student')->where('plan_type', 'trial')->count(),
                'free_users' => User::query()->where('role', 'student')->where('plan_type', 'free')->count(),
                'premium_users' => User::query()->where('role', 'student')->where('plan_type', 'premium')->count(),
                'practice_volume' => PracticeSession::query()->sum('question_count'),
                'mock_volume' => TaxonomyMockAttempt::query()->count(),
                'referrals' => Referral::query()->count(),
                'revenue' => Subscription::query()->sum('amount_paid'),
                'community_posts' => Doubt::query()->count(),
                'community_replies' => DoubtReply::query()->count(),
            ],
            'recent_students' => User::query()->where('role', 'student')->latest()->take(8)->get(),
            'community_snapshot' => [
                'pinned_admin' => Doubt::query()->with('user')->where('pin_slot', 'admin')->latest()->first(),
                'pinned_doubt' => Doubt::query()->with('user')->where('pin_slot', 'doubt')->latest()->first(),
            ],
        ]);
    }
}
