<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\AccountDeletionService;
use App\Services\ProfileUpdateVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request, AccountDeletionService $accountDeletionService, ProfileUpdateVerificationService $profileUpdateVerificationService): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'pendingDeletionRequest' => $accountDeletionService->pendingForUser($request->user()),
            'pendingProfileUpdateVerification' => $profileUpdateVerificationService->pendingForUser($request->user()),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(
        ProfileUpdateRequest $request,
        ProfileUpdateVerificationService $profileUpdateVerificationService
    ): RedirectResponse
    {
        $data = $request->validated();

        if (filled($data['email'] ?? null) && strcasecmp((string) $data['email'], (string) $request->user()->email) !== 0) {
            return Redirect::route('profile.edit')
                ->withErrors(['email' => 'Email address is locked. Contact support to change it.'])
                ->withInput();
        }

        if (! $profileUpdateVerificationService->requiresOtp($request->user(), $data)) {
            $profileUpdateVerificationService->applyDirectUpdate(
                $request->user(),
                $data,
                $request->file('avatar')
            );

            return Redirect::route('profile.edit')->with('status', 'profile-updated');
        }

        $verification = $profileUpdateVerificationService->start(
            $request->user(),
            $data,
            'website',
            $request->file('avatar')
        );

        return Redirect::route('profile.edit')->with(
            'status',
            sprintf(
                'OTP sent to your WhatsApp number %s. Verify it to save your profile changes.',
                $verification->delivery_destination
            )
        );
    }

    public function verifyUpdate(Request $request, ProfileUpdateVerificationService $profileUpdateVerificationService): RedirectResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string'],
            'otp' => ['required', 'digits:6'],
        ]);

        $verification = $profileUpdateVerificationService->forUserToken($request->user(), $data['verification_token']);

        if (! $verification) {
            return Redirect::route('profile.edit')->withErrors([
                'otp' => 'This profile update session is no longer active. Start again.',
            ]);
        }

        if ($verification->status === 'verified') {
            return Redirect::route('profile.edit')->with('status', 'profile-updated');
        }

        $profileUpdateVerificationService->verify($verification, $data['otp']);

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    public function resendUpdateOtp(Request $request, ProfileUpdateVerificationService $profileUpdateVerificationService): RedirectResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string'],
        ]);

        $verification = $profileUpdateVerificationService->pendingForUserToken($request->user(), $data['verification_token']);

        if (! $verification) {
            return Redirect::route('profile.edit')->withErrors([
                'otp' => 'This profile update session is no longer active. Start again.',
            ]);
        }

        $resent = $profileUpdateVerificationService->resend($verification);

        return Redirect::route('profile.edit')->with(
            'status',
            sprintf('A fresh OTP has been sent to your WhatsApp number %s.', $resent->delivery_destination)
        );
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request, AccountDeletionService $accountDeletionService): RedirectResponse
    {
        if ($accountDeletionService->pendingForUser($request->user())) {
            return Redirect::route('profile.edit')->with('status', 'Your account deletion is already scheduled. You can withdraw it anytime before the 7-day window ends.');
        }

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
            'confirmation' => ['required', 'in:DELETE'],
        ], [
            'password.current_password' => 'Your current password is incorrect.',
            'confirmation.in' => 'Type DELETE to confirm account deletion.',
        ]);

        $scheduledRequest = $accountDeletionService->request($request->user(), 'website', [
            'guard' => 'web',
        ]);

        return Redirect::route('profile.edit')->with(
            'status',
            sprintf(
                'Your account will be deleted after %s. You can withdraw this request anytime before then.',
                optional($scheduledRequest->scheduled_for)->toFormattedDateString()
            )
        );
    }

    public function withdrawDeletionRequest(Request $request, AccountDeletionService $accountDeletionService): RedirectResponse
    {
        $accountDeletionService->withdraw($request->user());

        return Redirect::route('profile.edit')->with('status', 'Your account deletion request has been withdrawn.');
    }
}
