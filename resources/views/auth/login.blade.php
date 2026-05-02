<x-guest-layout>
    <div class="mb-6">
        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Sign in</p>
        <h2 class="mt-3 text-3xl font-semibold text-white">Resume your prep cockpit</h2>
        <p class="mt-2 text-sm leading-6 text-slate-300">Use one of the seeded accounts below or sign up for a fresh trial profile.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Email or 10-digit mobile number</label>
            <input id="email" type="text" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field-control" placeholder="name@example.com or 9876543210">
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <label for="password" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" class="field-control">
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label class="flex items-center gap-3 rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-300">
            <input id="remember_me" type="checkbox" class="rounded border-slate-500 bg-slate-900" name="remember">
            Remember me on this device
        </label>

        <button class="primary-cta w-full justify-center" style="background: var(--accent); box-shadow: 0 16px 32px color-mix(in srgb, var(--accent) 24%, transparent);">Log In</button>
    </form>

    <div class="mt-6 rounded-2xl border border-white/8 bg-white/5 p-4 text-sm text-slate-300">
        <p class="font-medium text-white">Demo logins</p>
        <p class="mt-2">Admin: <span class="text-orange-200">admin@vertexexam.ai</span></p>
        <p>Premium: <span class="text-orange-200">premium@vertexexam.ai</span></p>
        <p>Trial: <span class="text-orange-200">trial@vertexexam.ai</span></p>
        <p>Free: <span class="text-orange-200">free@vertexexam.ai</span></p>
        <p class="mt-2">Password for all accounts: <span class="text-orange-200">password</span></p>
    </div>

    <div class="mt-6 flex items-center justify-between text-sm">
        @if (Route::has('password.request'))
            <a class="text-slate-300 hover:text-white" href="{{ route('password.request') }}">Forgot password?</a>
        @endif
        <div class="flex items-center gap-4">
            <a class="text-slate-300 hover:text-white" href="{{ route('admin.login') }}">Admin login</a>
            <a class="text-orange-200 hover:text-orange-100" href="{{ route('register') }}">Create trial account</a>
        </div>
    </div>
</x-guest-layout>
