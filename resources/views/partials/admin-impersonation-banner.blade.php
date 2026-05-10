@php
    $impersonation = session('admin_impersonation');
@endphp

@if (is_array($impersonation) && ! empty($impersonation['active']))
    <div class="border-b border-rose-300/30 bg-rose-500/90 text-white shadow-lg backdrop-blur-xl">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.24em] text-rose-100">You are viewing as student</p>
                <p class="mt-1 text-sm text-rose-50">
                    Support session active for {{ Auth::user()->name }}.
                    @if (! empty($impersonation['reason']))
                        Reason: {{ $impersonation['reason'] }}.
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('admin.impersonation.leave') }}">
                @csrf
                <button type="submit" class="inline-flex items-center justify-center rounded-2xl border border-white/20 bg-white/15 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/25">
                    Exit Student Session
                </button>
            </form>
        </div>
    </div>
@endif
