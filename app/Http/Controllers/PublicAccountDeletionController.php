<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PublicAccountDeletionController extends Controller
{
    public function create(): View
    {
        return view('legal.delete-account');
    }

    public function store(Request $request, AccountDeletionService $accountDeletionService): RedirectResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'confirmation' => ['accepted'],
        ]);

        $user = $this->findStudent((string) $validated['identifier']);

        if (! $user || ! Hash::check((string) $validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => 'The supplied account details are invalid.',
            ]);
        }

        $deletionRequest = $accountDeletionService->request($user, 'public_web', [
            'request_fingerprint' => hash_hmac(
                'sha256',
                implode('|', [$request->ip(), (string) $request->userAgent()]),
                (string) config('app.key')
            ),
        ]);

        return redirect()->route('account-deletion.create')->with([
            'status' => 'Your account deletion has been scheduled. You can sign in and withdraw it before the scheduled date.',
            'scheduled_for' => optional($deletionRequest->scheduled_for)->toDayDateTimeString(),
        ]);
    }

    protected function findStudent(string $identifier): ?User
    {
        $identifier = trim($identifier);
        $normalizedPhone = preg_replace('/\D+/', '', $identifier) ?: '';
        $localPhone = strlen($normalizedPhone) > 10
            ? substr($normalizedPhone, -10)
            : $normalizedPhone;

        return User::query()
            ->where('role', 'student')
            ->where(function ($query) use ($identifier, $normalizedPhone, $localPhone): void {
                $query->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)]);

                if ($normalizedPhone !== '') {
                    $query->orWhereIn('phone', array_values(array_unique(array_filter([
                        $identifier,
                        $normalizedPhone,
                        $localPhone,
                        $localPhone !== '' ? '+91'.$localPhone : null,
                        $localPhone !== '' ? '91'.$localPhone : null,
                    ]))));
                }
            })
            ->first();
    }
}
