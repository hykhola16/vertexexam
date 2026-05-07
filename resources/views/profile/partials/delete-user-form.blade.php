<section class="space-y-6">
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ __('Delete Account') }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ __('Your account will stay fully active during the 7-day review window. After that, the account and linked data will be permanently removed unless you withdraw the request first.') }}
        </p>
    </header>

    @if ($pendingDeletionRequest)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900">
            <p class="font-semibold">{{ __('Account deletion scheduled') }}</p>
            <p class="mt-1">
                {{ __('Your account is scheduled for deletion on :date. Until then, everything will continue working normally and you can still withdraw this request.', ['date' => optional($pendingDeletionRequest->scheduled_for)->format('d M Y')]) }}
            </p>
        </div>

        <form method="post" action="{{ route('profile.deletion.withdraw') }}">
            @csrf

            <x-secondary-button>
                {{ __('Withdraw Delete Request') }}
            </x-secondary-button>
        </form>
    @else
        <x-danger-button
            x-data=""
            x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
        >{{ __('Delete Account') }}</x-danger-button>

        <x-modal name="confirm-user-deletion" :show="$errors->userDeletion->isNotEmpty()" focusable>
            <form method="post" action="{{ route('profile.destroy') }}" class="p-6">
                @csrf
                @method('delete')

                <h2 class="text-lg font-medium text-gray-900">
                    {{ __('Schedule account deletion?') }}
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    {{ __('Your account will remain usable for 7 days. Enter your password and type DELETE to schedule removal. You can still withdraw the request before the deadline.') }}
                </p>

                <div class="mt-6 space-y-4">
                    <div>
                        <x-input-label for="password" value="{{ __('Password') }}" class="sr-only" />

                        <x-text-input
                            id="password"
                            name="password"
                            type="password"
                            class="mt-1 block w-3/4"
                            placeholder="{{ __('Password') }}"
                        />

                        <x-input-error :messages="$errors->userDeletion->get('password')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="confirmation" value="{{ __('Type DELETE to confirm') }}" class="sr-only" />

                        <x-text-input
                            id="confirmation"
                            name="confirmation"
                            type="text"
                            class="mt-1 block w-3/4"
                            placeholder="{{ __('Type DELETE to confirm') }}"
                        />

                        <x-input-error :messages="$errors->userDeletion->get('confirmation')" class="mt-2" />
                    </div>
                </div>

                <div class="mt-6 flex justify-end">
                    <x-secondary-button x-on:click="$dispatch('close')">
                        {{ __('Cancel') }}
                    </x-secondary-button>

                    <x-danger-button class="ms-3">
                        {{ __('Schedule Deletion') }}
                    </x-danger-button>
                </div>
            </form>
        </x-modal>
    @endif
</section>
