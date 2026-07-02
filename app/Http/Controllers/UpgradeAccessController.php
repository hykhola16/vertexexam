<?php

namespace App\Http\Controllers;

use App\Services\Auth\StudentSingleSessionService;
use App\Services\UpgradeLoginTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class UpgradeAccessController extends Controller
{
    public function __invoke(
        Request $request,
        UpgradeLoginTokenService $upgradeLoginTokenService,
        StudentSingleSessionService $studentSingleSessionService,
    ): RedirectResponse|View|Response
    {
        if ($request->user()) {
            return redirect()->route('billing.plans');
        }

        $plainToken = trim((string) $request->query('token', ''));
        if ($plainToken === '') {
            return view('payments.upgrade-token-expired', [
                'reason' => 'Secure sign-in token missing hai. App se dobara Upgrade Plan open karein.',
            ]);
        }

        $loginToken = $upgradeLoginTokenService->consume($plainToken, $request);
        if (! $loginToken || ! $loginToken->user) {
            return response()->view('payments.upgrade-token-expired', [
                'reason' => 'Yeh secure sign-in link expire ho chuka hai ya pehle use ho chuka hai.',
            ], 403);
        }

        Auth::login($loginToken->user);
        $request->session()->regenerate();
        $studentSingleSessionService->activateWebSession($loginToken->user, $request, 'student_upgrade_web');
        $request->session()->put('upgrade.return_url', $loginToken->return_url);
        $request->session()->put('upgrade.source', $loginToken->source);
        $request->session()->put('upgrade.token_id', $loginToken->id);

        return redirect()->route('billing.plans');
    }
}
