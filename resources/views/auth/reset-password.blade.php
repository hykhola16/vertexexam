<x-guest-layout>
    @php
        $channels = collect($verificationPayload['channels'] ?? [])->filter()->values();
        $hasWhatsapp = filled(data_get($verificationPayload, 'destinations.whatsapp'));
        $hasEmail = filled(data_get($verificationPayload, 'destinations.email'));
    @endphp

    <div class="mb-4 text-sm text-gray-600">
        @if ($verification->status === 'pending')
            {{ __('Enter the 6-digit OTP we sent to your available contact channel.') }}
        @elseif ($verification->status === 'otp_verified')
            {{ __('OTP verified. Set your new password below.') }}
        @else
            {{ __('This password reset session is no longer active. Start again to receive a new OTP.') }}
        @endif
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    @if ($verification->status === 'pending')
        <div class="mb-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
            <p class="font-semibold text-slate-900">{{ __('OTP delivery details') }}</p>
            @if ($hasWhatsapp)
                <p class="mt-2">{{ __('WhatsApp') }}: {{ data_get($verificationPayload, 'destinations.whatsapp') }}</p>
            @endif
            @if ($hasEmail)
                <p class="mt-1">{{ __('Email') }}: {{ data_get($verificationPayload, 'destinations.email') }}</p>
            @endif
            @if ($channels->isEmpty())
                <p class="mt-2">{{ __('The OTP was sent to the available contact method on your account.') }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route('password.verify') }}">
            @csrf
            <input type="hidden" name="verification_token" value="{{ $verification->public_token }}">

            <div>
                <x-input-label for="otp" :value="__('OTP')" />
                <x-text-input id="otp" class="block mt-1 w-full" type="text" name="otp" :value="old('otp')" required autofocus inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                <x-input-error :messages="$errors->get('otp')" class="mt-2" />
            </div>

            <div class="flex items-center justify-end mt-4">
                <x-primary-button>
                    {{ __('Verify OTP') }}
                </x-primary-button>
            </div>
        </form>

        <form method="POST" action="{{ route('password.resend') }}" class="mt-4">
            @csrf
            <input type="hidden" name="verification_token" value="{{ $verification->public_token }}">

            <div class="flex items-center justify-end">
                <x-secondary-button type="submit">
                    {{ __('Resend OTP') }}
                </x-secondary-button>
            </div>
        </form>
    @elseif ($verification->status === 'otp_verified')
        <form method="POST" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="verification_token" value="{{ $verification->public_token }}">

            <div class="mt-4">
                <x-input-label for="password" :value="__('Password')" />
                <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autofocus autocomplete="new-password" />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <div class="mt-4">
                <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
                <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
            </div>

            <div class="flex items-center justify-end mt-4">
                <x-primary-button>
                    {{ __('Reset Password') }}
                </x-primary-button>
            </div>
        </form>
    @else
        <div class="flex items-center justify-end mt-4">
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-500">
                {{ __('Start Again') }}
            </a>
        </div>
    @endif
</x-guest-layout>
