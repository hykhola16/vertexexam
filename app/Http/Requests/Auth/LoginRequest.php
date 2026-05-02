<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->credentials(), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->normalizedLoginIdentifier()).'|'.$this->ip());
    }

    /**
     * Resolve credentials for email or 10-digit phone logins.
     *
     * @return array<string, string>
     */
    protected function credentials(): array
    {
        $identifier = $this->normalizedLoginIdentifier();

        if ($this->looksLikePhoneLogin($identifier)) {
            return [
                'phone' => $this->normalizePhoneLogin($identifier),
                'password' => (string) $this->input('password'),
            ];
        }

        return [
            'email' => Str::lower($identifier),
            'password' => (string) $this->input('password'),
        ];
    }

    protected function normalizedLoginIdentifier(): string
    {
        return trim((string) $this->input('email', ''));
    }

    protected function looksLikePhoneLogin(string $identifier): bool
    {
        if (str_contains($identifier, '@')) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', $identifier);

        return in_array(strlen($digits), [10, 11, 12], true);
    }

    protected function normalizePhoneLogin(string $identifier): string
    {
        $digits = preg_replace('/\D+/', '', $identifier);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }
}
