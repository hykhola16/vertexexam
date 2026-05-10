@php
    $pendingProfilePayload = (array) data_get($pendingProfileUpdateVerification, 'pending_payload', []);
    $defaultName = old('name', data_get($pendingProfilePayload, 'name', $user->name));
    $defaultEmail = old('email', $user->email);
    $defaultPhone = old('phone', data_get($pendingProfilePayload, 'phone', $user->phone));
@endphp

<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __("Update your account details. WhatsApp OTP is required only when you change your mobile number.") }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form
        method="post"
        action="{{ route('profile.update') }}"
        enctype="multipart/form-data"
        class="mt-6 space-y-6"
        x-data="{ phone: @js((string) $defaultPhone), originalPhone: @js((string) $user->phone) }"
    >
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="$defaultName" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full bg-gray-100 text-gray-500" :value="$defaultEmail" required autocomplete="username" readonly />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />
            <p class="mt-2 text-xs text-gray-500">
                {{ __('Email is locked. Contact support to edit the email id.') }}
            </p>

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-gray-800">
                        {{ __('Your email address is unverified.') }}

                        <button form="send-verification" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-green-600">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div>
            <x-input-label for="phone" :value="__('WhatsApp Number')" />
            <x-text-input
                id="phone"
                name="phone"
                type="text"
                class="mt-1 block w-full"
                :value="$defaultPhone"
                required
                autocomplete="tel"
                x-model="phone"
            />
            <x-input-error class="mt-2" :messages="$errors->get('phone')" />
        </div>

        <div>
            <x-input-label for="avatar" :value="__('Profile Image')" />
            <input id="avatar" name="avatar" type="file" accept="image/*" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-700 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            <x-input-error class="mt-2" :messages="$errors->get('avatar')" />
        </div>

        <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800">
            {{ __('Name, avatar, exam, and location changes save directly. WhatsApp OTP is sent only when you change your mobile number.') }}
        </p>

        @if (! $pendingProfileUpdateVerification)
            <div class="flex items-center gap-4">
                <x-primary-button x-text="phone.trim() !== originalPhone.trim() ? @js(__('Send OTP')) : @js(__('Submit Changes'))">
                    {{ __('Submit Changes') }}
                </x-primary-button>

                @if (session('status') === 'profile-updated')
                    <p
                        x-data="{ show: true }"
                        x-show="show"
                        x-transition
                        x-init="setTimeout(() => show = false, 2000)"
                        class="text-sm text-gray-600"
                    >{{ __('Saved.') }}</p>
                @endif
            </div>
        @endif
    </form>

    @if ($pendingProfileUpdateVerification)
        <div class="mt-6 rounded-2xl border border-orange-200 bg-orange-50 p-5">
            <h3 class="text-base font-semibold text-orange-900">{{ __('Verify Profile Changes') }}</h3>
            <p class="mt-2 text-sm text-orange-800">
                {{ __('We sent an OTP to your WhatsApp number') }} <strong>{{ $pendingProfileUpdateVerification->delivery_destination }}</strong>.
                {{ __('Enter it below, then press Submit Changes to finish saving the mobile number update.') }}
            </p>

            <form method="post" action="{{ route('profile.update.verify') }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="verification_token" value="{{ $pendingProfileUpdateVerification->public_token }}">
                <div>
                    <x-input-label for="otp" :value="__('OTP')" />
                    <x-text-input id="otp" name="otp" type="text" class="mt-1 block w-full" inputmode="numeric" maxlength="6" required />
                    <x-input-error class="mt-2" :messages="$errors->get('otp')" />
                </div>

                <div class="flex items-center gap-3">
                    <x-primary-button>{{ __('Submit Changes') }}</x-primary-button>
                </div>
            </form>

            <form method="post" action="{{ route('profile.update.resend') }}" class="mt-3">
                @csrf
                <input type="hidden" name="verification_token" value="{{ $pendingProfileUpdateVerification->public_token }}">
                <button type="submit" class="text-sm font-medium text-orange-900 underline underline-offset-4">
                    {{ __('Resend OTP') }}
                </button>
            </form>
        </div>
    @endif
</section>
