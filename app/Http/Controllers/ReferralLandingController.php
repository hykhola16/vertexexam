<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;

class ReferralLandingController extends Controller
{
    public function show(string $referralCode): View
    {
        $normalizedCode = strtoupper(trim($referralCode));

        $referrer = User::query()
            ->where('referral_code', $normalizedCode)
            ->firstOrFail();

        return view('referrals.show', [
            'referrer' => $referrer,
            'referralCode' => $normalizedCode,
            'posterUrl' => asset('images/referrals/refer-and-earn-poster.webp'),
            'registerUrl' => route('register', ['ref' => $normalizedCode]),
        ]);
    }
}
