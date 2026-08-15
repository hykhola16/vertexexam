<x-guest-layout>
    <div class="space-y-6 text-sm leading-7 text-slate-300">
        <div>
            <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Account controls</p>
            <h2 class="mt-3 text-3xl font-semibold text-white">Delete your VertexExam account</h2>
            <p class="mt-2">Submit this form to schedule permanent account deletion. Your request has a 7-day safety window during which you can sign in and withdraw it.</p>
        </div>

        @if (session('status'))
            <div class="rounded-2xl border border-emerald-400/30 bg-emerald-400/10 p-4 text-emerald-100" role="status">
                <p class="font-semibold">{{ session('status') }}</p>
                @if (session('scheduled_for'))
                    <p class="mt-1">Scheduled for: {{ session('scheduled_for') }}</p>
                @endif
            </div>
        @endif

        <div class="rounded-2xl border border-white/10 bg-white/5 p-5">
            <p class="font-semibold text-white">What will be removed</p>
            <p class="mt-2">Your profile, authentication access, study activity, community content attribution, and app tokens will be deleted or anonymized after the safety window. Limited transaction or compliance records may be retained where legally required.</p>
        </div>

        <form method="POST" action="{{ route('account-deletion.store') }}" class="space-y-5">
            @csrf

            <div>
                <x-input-label for="identifier" value="Email address or mobile number" />
                <x-text-input id="identifier" name="identifier" type="text" class="mt-1 block w-full" :value="old('identifier')" required autocomplete="username" />
                <x-input-error class="mt-2" :messages="$errors->get('identifier')" />
            </div>

            <div>
                <x-input-label for="password" value="Current password" />
                <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" required autocomplete="current-password" />
                <x-input-error class="mt-2" :messages="$errors->get('password')" />
            </div>

            <label class="flex items-start gap-3 rounded-2xl border border-red-400/20 bg-red-400/5 p-4">
                <input name="confirmation" value="1" type="checkbox" class="mt-1 rounded border-white/20 bg-slate-950 text-red-500 focus:ring-red-500" required>
                <span>I understand that this schedules permanent deletion and that I must sign in within 7 days if I want to withdraw the request.</span>
            </label>
            <x-input-error :messages="$errors->get('confirmation')" />

            <button type="submit" class="inline-flex items-center rounded-xl bg-red-500 px-5 py-3 font-semibold text-white transition hover:bg-red-400 focus:outline-none focus:ring-2 focus:ring-red-300">
                Schedule account deletion
            </button>
        </form>
    </div>
</x-guest-layout>
