<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use Illuminate\Contracts\View\View;

class ReferralController extends Controller
{
    public function index(): View
    {
        return view('admin.referrals.index', [
            'referrals' => Referral::query()->with(['referrer', 'referredUser', 'rewards'])->latest()->paginate(20),
        ]);
    }
}
