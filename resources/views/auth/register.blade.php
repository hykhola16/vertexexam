<x-guest-layout>
    <div class="mb-6">
        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Start trial</p>
        <h2 class="mt-3 text-3xl font-semibold text-white">Create your AI-powered exam profile</h2>
        <p class="mt-2 text-sm leading-6 text-slate-300">You’ll enter the premium-style trial automatically and can attach a referral code during signup.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf

        <div>
            <label for="name" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Full Name</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus autocomplete="name" class="field-control">
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <label for="phone" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Phone</label>
            <input id="phone" type="text" name="phone" value="{{ old('phone') }}" autocomplete="tel" class="field-control">
            <x-input-error :messages="$errors->get('phone')" class="mt-2" />
        </div>

        <div>
            <label for="email" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" class="field-control">
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <label for="referral_code" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Referral Code</label>
            <input id="referral_code" type="text" name="referral_code" value="{{ old('referral_code') }}" class="field-control" placeholder="Optional">
            <x-input-error :messages="$errors->get('referral_code')" class="mt-2" />
        </div>

        <div>
            <label for="password" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password" class="field-control">
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <label for="password_confirmation" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Confirm Password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="field-control">
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <button class="primary-cta w-full justify-center">Create Account</button>
    </form>

    <div class="mt-6 text-sm text-slate-300">
        Already registered?
        <a class="ml-2 text-orange-200 hover:text-orange-100" href="{{ route('login') }}">Sign in</a>
    </div>
</x-guest-layout>
