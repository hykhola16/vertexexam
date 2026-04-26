<x-guest-layout>
    <div class="mb-6">
        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Admin sign in</p>
        <h2 class="mt-3 text-3xl font-semibold text-white">Open the Vertex admin console</h2>
        <p class="mt-2 text-sm leading-6 text-slate-300">Use an admin account to manage exams, questions, pricing, mocks, and student operations.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('admin.login.store') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Admin email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field-control">
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <label for="password" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" class="field-control">
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label class="flex items-center gap-3 rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-300">
            <input id="remember_me" type="checkbox" class="rounded border-slate-500 bg-slate-900" name="remember">
            Keep this admin session active
        </label>

        <button class="primary-cta w-full justify-center">Log In To Admin</button>
    </form>

    <div class="mt-6 rounded-2xl border border-white/8 bg-white/5 p-4 text-sm text-slate-300">
        <p class="font-medium text-white">Admin demo login</p>
        <p class="mt-2">Email: <span class="text-orange-200">admin@vertexexam.ai</span></p>
        <p>Password: <span class="text-orange-200">password</span></p>
    </div>

    <div class="mt-6 flex items-center justify-between text-sm">
        <a class="text-slate-300 hover:text-white" href="{{ route('login') }}">Student login</a>
        <a class="text-orange-200 hover:text-orange-100" href="{{ url('/') }}">Back to website</a>
    </div>
</x-guest-layout>
