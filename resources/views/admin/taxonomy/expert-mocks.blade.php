<x-layouts.admin
    title="Expert Mock Workspace"
    eyebrow="Assessment System"
    heading="Create Expert Mock"
    subheading="Create exact fixed-order mocks, manage existing expert mocks, and open a dedicated upload workspace for JSON/XLSX question ingestion."
>
    @php
        $planLabels = ['trial' => 'Trial', 'free' => 'Free', 'premium' => 'Premium'];
        $selectedPlans = collect(old('allowed_plan_types', $formDefaults['allowed_plan_types'] ?? []))
            ->map(fn ($plan) => (string) $plan)
            ->all();
    @endphp
    <div class="space-y-6">
        <div class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
            <section class="admin-card">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-white">{{ $editingMock ? 'Edit Expert Mock' : 'Create Expert Mock' }}</p>
                        <p class="mt-2 text-sm text-slate-300">
                            {{ $editingMock
                                ? 'Metadata yahin update hoti hai. Questions add karne ke liye mock detail page open karo.'
                                : 'Pehle mock shell banao, phir uske detail page par JSON paste ya XLSX/CSV upload karke exact paper order me questions add karo.' }}
                        </p>
                    </div>
                    @if ($editingMock)
                        <a href="{{ route('admin.taxonomy.expert-mocks.index') }}" class="secondary-cta">New Mock Form</a>
                    @endif
                </div>

                <form
                    method="POST"
                    action="{{ $editingMock ? route('admin.taxonomy.expert-mocks.update', $editingMock) : route('admin.taxonomy.expert-mocks.store') }}"
                    class="mt-6 space-y-5"
                >
                    @csrf
                    @if ($editingMock)
                        @method('PUT')
                    @endif

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="block text-sm text-slate-200">
                            <span>Choose Exam</span>
                            <select name="taxonomy_exam_id" class="admin-input mt-2 w-full">
                                <option value="">Select exam</option>
                                @foreach ($exams as $exam)
                                    <option
                                        value="{{ $exam->id }}"
                                        @selected((string) old('taxonomy_exam_id', $formDefaults['taxonomy_exam_id']) === (string) $exam->id)
                                    >
                                        {{ $exam->name }}
                                    </option>
                                @endforeach
                            </select>
                        </label>

                        <label class="block text-sm text-slate-200">
                            <span>Mock Title</span>
                            <input
                                type="text"
                                name="name"
                                class="admin-input mt-2 w-full"
                                value="{{ old('name', $formDefaults['name']) }}"
                                placeholder="Blank chhodo to auto title ban jayega"
                            >
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                        <label class="block text-sm text-slate-200">
                            <span>Max Questions</span>
                            <input type="number" min="1" name="max_questions" class="admin-input mt-2 w-full" value="{{ old('max_questions', $formDefaults['max_questions']) }}">
                        </label>

                        <label class="block text-sm text-slate-200">
                            <span>Duration (mins)</span>
                            <input type="number" min="1" name="duration_minutes" class="admin-input mt-2 w-full" value="{{ old('duration_minutes', $formDefaults['duration_minutes']) }}">
                        </label>

                        <label class="block text-sm text-slate-200">
                            <span>Marks / Question</span>
                            <input type="number" min="0.01" step="0.01" name="mark_per_question" class="admin-input mt-2 w-full" value="{{ old('mark_per_question', $formDefaults['mark_per_question']) }}">
                        </label>

                        <label class="block text-sm text-slate-200">
                            <span>Negative Mark</span>
                            <input type="number" min="0" step="0.01" name="negative_mark" class="admin-input mt-2 w-full" value="{{ old('negative_mark', $formDefaults['negative_mark']) }}">
                        </label>

                        <label class="block text-sm text-slate-200">
                            <span>Unattempted Penalty</span>
                            <input type="number" min="0" step="0.01" name="unselected_penalty" class="admin-input mt-2 w-full" value="{{ old('unselected_penalty', $formDefaults['unselected_penalty']) }}">
                        </label>
                    </div>

                    <label class="block text-sm text-slate-200">
                        <span>Student View Mode</span>
                        <select name="student_view_mode" class="admin-input mt-2 w-full">
                            <option value="fixed" @selected(old('student_view_mode', $formDefaults['student_view_mode']) === 'fixed')>Fixed Expert Series</option>
                            <option value="random" @selected(old('student_view_mode', $formDefaults['student_view_mode']) === 'random')>Random Order</option>
                        </select>
                    </label>

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-4 text-sm text-slate-200">
                            <input type="hidden" name="admin_active" value="0">
                            <input
                                type="checkbox"
                                name="admin_active"
                                value="1"
                                class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                                @checked(old('admin_active', $formDefaults['admin_active']))
                            >
                            <span>Student ke liye publish rakho</span>
                        </label>

                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-white">Allowed Student Plans</p>
                                    <p class="mt-1 text-xs text-slate-400">Select the student types who can attempt this expert mock.</p>
                                </div>
                                <span class="rounded-full border border-orange-400/20 bg-orange-500/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-orange-100">
                                    Access Control
                                </span>
                            </div>

                            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                                @foreach ($planLabels as $planValue => $planLabel)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-white/10 bg-slate-950/70 px-4 py-3 text-sm text-slate-100 transition hover:border-orange-400/40 hover:bg-slate-900/90">
                                        <input
                                            type="checkbox"
                                            name="allowed_plan_types[]"
                                            value="{{ $planValue }}"
                                            class="h-4 w-4 rounded border-white/20 bg-slate-950 text-orange-400 accent-orange-400"
                                            @checked(in_array($planValue, $selectedPlans, true))
                                        >
                                        <div>
                                            <span class="block font-semibold text-white">{{ $planLabel }}</span>
                                            <span class="block text-xs text-slate-400">
                                                @if ($planValue === 'trial')
                                                    Trial students only
                                                @elseif ($planValue === 'free')
                                                    Free users only
                                                @else
                                                    Premium users only
                                                @endif
                                            </span>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                            <p class="mt-3 text-xs text-slate-400">Selected plans wale students hi is mock ko dekh aur attempt kar payenge.</p>
                        </div>
                    </div>

                    <label class="flex items-center gap-3 text-sm text-slate-200">
                        <input
                            type="checkbox"
                            name="negative_mark_enabled"
                            value="1"
                            class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                            @checked(old('negative_mark_enabled', $formDefaults['negative_mark_enabled']))
                        >
                        <span>Enable negative marking</span>
                    </label>

                    <label class="block text-sm text-slate-200">
                        <span>Internal Comment</span>
                        <textarea name="comment" class="admin-input mt-2 min-h-28 w-full">{{ old('comment', $formDefaults['comment']) }}</textarea>
                    </label>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">{{ $editingMock ? 'Update Expert Mock' : 'Create Expert Mock' }}</button>
                        @if ($editingMock)
                            <a href="{{ route('admin.taxonomy.expert-mocks.show', $editingMock) }}" class="secondary-cta">Open Upload Workspace</a>
                        @endif
                    </div>
                </form>
            </section>

            <section class="admin-card border border-amber-300/40 bg-slate-950/85">
                <p class="text-xs uppercase tracking-[0.2em] text-amber-100">Expert Upload Rules</p>
                <div class="mt-4 space-y-4 text-sm text-slate-100">
                    <p>Expert mock fixed-order paper hota hai, isliye upload ki har valid row usi order me mock me add hoti hai.</p>
                    <p>Question bank me same question milne par naya duplicate create nahi hoga. Existing question update/overwrite hoga aur mock ussi updated question ko use karega.</p>
                    <p>Same upload ke andar duplicate rows preview me hi flag hongi, taaki admin galti final import se pehle dekh sake.</p>
                    <p>Mock tabhi live hoga jab publish toggle on ho aur kam se kam ek valid question attach ho.</p>
                    <p>Multiple JSON/XLSX uploads allowed hain, lekin total linked questions Max Questions limit cross nahi kar sakte.</p>
                </div>
            </section>
        </div>

        <section class="admin-card">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">Existing Expert Mocks</p>
                    <p class="mt-2 text-sm text-slate-300">Create, edit, delete, ya directly upload workspace kholkar questions add karo.</p>
                </div>

                <form method="GET" action="{{ route('admin.taxonomy.expert-mocks.index') }}" class="flex flex-wrap gap-3">
                    <input
                        type="text"
                        name="search"
                        value="{{ $filters['search'] ?? '' }}"
                        class="admin-input min-w-[260px]"
                        placeholder="Search by mock title, slug, comment, exam"
                    >
                    <button type="submit" class="primary-cta">Search</button>
                    <a href="{{ route('admin.taxonomy.expert-mocks.index') }}" class="secondary-cta">Clear</a>
                </form>
            </div>

            <div class="mt-5 grid gap-4 xl:grid-cols-2">
                @forelse ($expertMocks as $mock)
                    @php
                        $allowedPlans = collect(data_get($mock->meta, 'allowed_plan_types', []))
                            ->map(fn ($plan) => $planLabels[$plan] ?? ucfirst((string) $plan))
                            ->all();
                        $adminActive = (bool) data_get($mock->meta, 'admin_active', true);
                        $statusLabel = $mock->is_active ? 'Live' : ($adminActive ? 'Draft' : 'Inactive');
                        $statusClasses = $mock->is_active
                            ? 'border-emerald-400/40 text-emerald-200'
                            : ($adminActive ? 'border-amber-400/40 text-amber-200' : 'border-slate-500/40 text-slate-300');
                    @endphp
                    <article class="rounded-3xl border border-white/10 bg-white/5 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p class="text-lg font-semibold text-white">{{ $mock->name }}</p>
                                <p class="mt-1 text-xs uppercase tracking-[0.18em] text-orange-200">{{ $mock->exam?->name }} | Expert Mock</p>
                            </div>
                            <span class="rounded-full border px-3 py-1 text-xs {{ $statusClasses }}">
                                {{ $statusLabel }}
                            </span>
                        </div>

                        <div class="mt-4 grid gap-3 sm:grid-cols-3">
                            <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Questions</p>
                                <p class="mt-2 text-lg font-semibold text-white">{{ $mock->mock_questions_count }} / {{ data_get($mock->meta, 'max_questions', $mock->mock_questions_count) }}</p>
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Duration</p>
                                <p class="mt-2 text-lg font-semibold text-white">{{ $mock->duration_minutes }} min</p>
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Student View</p>
                                <p class="mt-2 text-lg font-semibold text-white">{{ data_get($mock->meta, 'student_view_mode') === 'random' ? 'Random' : 'Fixed' }}</p>
                            </div>
                        </div>

                        <div class="mt-4 rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Student Access</p>
                            <p class="mt-2 text-sm text-slate-100">{{ implode(', ', $allowedPlans) ?: 'All plans' }}</p>
                        </div>

                        <p class="mt-4 text-sm text-slate-300">{{ $mock->comment ?: 'No internal note added.' }}</p>

                        <div class="mt-5 flex flex-wrap gap-3">
                            <a href="{{ route('admin.taxonomy.expert-mocks.show', $mock) }}" class="primary-cta">Add Questions</a>
                            <a href="{{ route('admin.taxonomy.expert-mocks.index', ['edit' => $mock->id]) }}" class="secondary-cta">Edit Mock</a>
                            <form method="POST" action="{{ route('admin.taxonomy.mocks.destroy', $mock) }}" onsubmit="return confirm('Delete this expert mock and its linked attempts? This action cannot be undone.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="secondary-cta">Delete Mock</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <div class="rounded-3xl border border-dashed border-white/15 bg-white/[0.03] px-6 py-10 text-center text-slate-300 xl:col-span-2">
                        Abhi tak koi expert mock create nahi hua. Upar se pehla expert mock shell banao.
                    </div>
                @endforelse
            </div>

            <div class="mt-5">
                {{ $expertMocks->links() }}
            </div>
        </section>
    </div>
</x-layouts.admin>
