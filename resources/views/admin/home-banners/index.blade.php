<x-layouts.admin title="Home Banners" eyebrow="Home" heading="Home banners" subheading="Manage data-driven hero banners for web and app without hardcoding user-state slides.">
    @php
        $platforms = $options['platforms'] ?? [];
        $planTypes = $options['plan_types'] ?? [];
        $userStates = $options['user_states'] ?? [];
        $exams = $options['exams'] ?? collect();
    @endphp

    <div class="grid gap-6 xl:grid-cols-[0.9fr,1.1fr]">
        <section class="admin-card">
            <div class="admin-section-head">
                <div class="admin-section-copy">
                    <h3>Banner Settings</h3>
                    <p class="muted">Control how many matched banners the student home slider can show at once.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.home-banners.settings.update') }}" class="space-y-4" style="margin-top:18px;">
                @csrf
                @method('PUT')
                <label class="admin-filter-field">
                    <span>Visible Banner Limit</span>
                    <input class="admin-input" type="number" min="1" max="8" name="limit" value="{{ old('limit', $config['limit'] ?? 4) }}">
                </label>
                <button class="primary-cta">Save Banner Settings</button>
            </form>

            <div class="admin-section-head" style="margin-top:26px;">
                <div class="admin-section-copy">
                    <h3>Create Banner</h3>
                    <p class="muted">Upload an image, choose targeting rules, and define the CTA payload that web/app should open.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.home-banners.store') }}" enctype="multipart/form-data" class="space-y-4" style="margin-top:18px;">
                @csrf
                @include('admin.home-banners.partials.form-fields', ['banner' => null, 'platforms' => $platforms, 'planTypes' => $planTypes, 'userStates' => $userStates, 'exams' => $exams])
                <button class="primary-cta">Create Banner</button>
            </form>
        </section>

        <section class="admin-card">
            <div class="admin-section-head">
                <div class="admin-section-copy">
                    <h3>Existing Banners</h3>
                    <p class="muted">Matched banners are resolved by targeting rules first, then priority, then display order.</p>
                </div>
            </div>

            <div class="mt-5 space-y-5">
                @forelse ($banners as $banner)
                    <article class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                        <div class="mb-4 flex items-start justify-between gap-4">
                            <div>
                                <p class="text-lg font-semibold text-white">{{ $banner['title'] }}</p>
                                <p class="mt-1 text-sm text-slate-300">{{ $banner['subtitle'] ?: 'No subtitle configured.' }}</p>
                                <p class="mt-2 text-xs uppercase tracking-[0.18em] text-slate-400">
                                    {{ $banner['is_active'] ? 'Active' : 'Inactive' }} • Priority {{ $banner['priority'] }} • Order {{ $banner['display_order'] }}
                                </p>
                            </div>
                            @if ($banner['image_url'])
                                <img src="{{ $banner['image_url'] }}" alt="{{ $banner['title'] }}" class="h-20 w-32 rounded-2xl object-cover">
                            @endif
                        </div>

                        <form method="POST" action="{{ route('admin.home-banners.update', $banner['id']) }}" enctype="multipart/form-data" class="space-y-4">
                            @csrf
                            @method('PUT')
                            @include('admin.home-banners.partials.form-fields', ['banner' => $banner, 'platforms' => $platforms, 'planTypes' => $planTypes, 'userStates' => $userStates, 'exams' => $exams])
                            <div class="flex flex-wrap gap-3">
                                <button class="primary-cta">Save Changes</button>
                                <button type="submit" form="delete-banner-{{ $banner['id'] }}" class="secondary-cta" style="background:#7f1d1d;color:#fff;border-color:#991b1b;">Delete Banner</button>
                            </div>
                        </form>

                        <form id="delete-banner-{{ $banner['id'] }}" method="POST" action="{{ route('admin.home-banners.destroy', $banner['id']) }}" class="hidden">
                            @csrf
                            @method('DELETE')
                        </form>
                    </article>
                @empty
                    <div class="rounded-[24px] border border-white/8 bg-white/5 px-5 py-6 text-sm text-slate-300">
                        No home banners yet. Create the first one from the left panel.
                    </div>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.admin>
