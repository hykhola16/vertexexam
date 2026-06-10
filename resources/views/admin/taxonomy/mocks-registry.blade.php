<x-layouts.admin title="Taxonomy Mock List" eyebrow="Assessment System" heading="Mock List" subheading="Review the live taxonomy mock library built from the current question bank and used by the student mock center.">
    <div class="space-y-6">
        <div class="admin-card border border-amber-400/25 bg-amber-500/10">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs uppercase tracking-[0.2em] text-amber-200">Live Taxonomy Layer</p>
                    <p class="mt-2 text-sm text-amber-50">Yeh page live taxonomy mocks ke liye hai jo current admin workflow aur student delivery flow ke saath aligned hain.</p>
                </div>
                <a href="{{ route('admin.taxonomy.mocks.index') }}" class="secondary-cta">Create Mock</a>
            </div>
        </div>

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.taxonomy.mocks.registry') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-[0.7fr,1fr,auto]">
                <label class="block text-sm text-slate-200">
                    <span>Type Filter</span>
                    <select name="type" class="admin-input mt-2 w-full">
                        @foreach ($mockTypes as $mockType)
                            <option value="{{ $mockType['value'] }}" @selected(($filters['type'] ?? 'all') === $mockType['value'])>{{ $mockType['label'] }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Search</span>
                    <input name="search" value="{{ $filters['search'] ?? '' }}" class="admin-input mt-2 w-full" type="text" placeholder="Search by mock name, exam, slug, or comment">
                </label>

                <div class="flex items-end gap-3">
                    <button type="submit" class="primary-cta">Apply Filters</button>
                    <a href="{{ route('admin.taxonomy.mocks.registry') }}" class="secondary-cta">Clear</a>
                </div>
            </form>
        </section>

        <section class="admin-card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-white">Created Mocks</p>
                    <p class="mt-1 text-sm text-slate-300">Showing {{ $mocks->firstItem() ?? 0 }}-{{ $mocks->lastItem() ?? 0 }} of {{ $mocks->total() }} saved taxonomy mocks.</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-sm text-slate-300">
                    Only live taxonomy question bank data is used here.
                </div>
            </div>

            @if ($mocks->isEmpty())
                <div class="mt-5 rounded-2xl border border-dashed border-white/15 px-5 py-8 text-center text-sm text-slate-300">
                    Abhi tak koi taxonomy mock save nahi hua. Pehla mock builder se create karo.
                </div>
            @else
                <div class="mt-5 grid gap-4 lg:grid-cols-2">
                    @foreach ($mocks as $mock)
                        <article class="rounded-[26px] border border-white/10 bg-white/5 p-5">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-white">{{ $mock->name }}</p>
                                    <p class="mt-1 text-xs uppercase tracking-[0.18em] text-orange-200">{{ strtoupper($mock->mock_type) }} | {{ $mock->exam?->name }}</p>
                                </div>
                                <span class="rounded-full border border-white/10 bg-slate-950/50 px-3 py-1 text-xs text-slate-300">{{ $mock->created_at?->format('d M Y') }}</span>
                            </div>

                            <div class="mt-4 grid gap-3 md:grid-cols-2">
                                <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Questions / Time</p>
                                    <p class="mt-2 text-sm text-white">{{ $mock->total_questions }} questions | {{ $mock->duration_minutes }} minutes</p>
                                </div>
                                <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Order Mode</p>
                                    <p class="mt-2 text-sm text-white">
                                        {{ $mock->order_mode === 'fixed' ? 'Fixed Paper Order' : ($mock->order_mode === 'subject_ordered' ? 'Subject-wise Order' : 'Random Shuffle') }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4 rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Subjects</p>
                                <p class="mt-2 text-sm text-slate-200">
                                    {{ collect(data_get($mock->builder_payload, 'subjects', []))->pluck('subject_name')->filter()->implode(', ') ?: 'Not available' }}
                                </p>
                            </div>

                            <div class="mt-4 rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Comment</p>
                                <p class="mt-2 text-sm text-slate-200">{{ $mock->comment ?: 'No comment added.' }}</p>
                            </div>

                            <div class="mt-5 flex flex-wrap gap-3">
                                <a href="{{ route('admin.taxonomy.mocks.show', $mock) }}" class="primary-cta">Preview Questions</a>
                                @if ($mock->mock_type !== 'pyq')
                                    <a href="{{ route('admin.taxonomy.mocks.edit', $mock) }}" class="secondary-cta">Edit Mock</a>
                                @else
                                    <span class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300">Manage from preview page. PYQ paper order stays fixed.</span>
                                @endif
                                <form method="POST" action="{{ route('admin.taxonomy.mocks.destroy', $mock) }}" onsubmit="return confirm('Delete this mock and its linked attempts/performance records? This action cannot be undone.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="secondary-cta">Delete Mock</button>
                                </form>
                                <span class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300">{{ $mock->mock_questions_count }} pulled questions</span>
                            </div>
                        </article>
                    @endforeach
                </div>

                <div class="mt-5">
                    {{ $mocks->links() }}
                </div>
            @endif
        </section>
    </div>
</x-layouts.admin>
