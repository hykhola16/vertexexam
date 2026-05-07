<x-layouts.admin title="Legacy Exam Management" eyebrow="Catalog" heading="Legacy exam management (V1)" subheading="This page belongs to the old V1 exam system. Use V2 Exams for taxonomy subjects, V2 questions, V2 mocks, and the student mock page flow.">
    <div class="grid gap-6 2xl:grid-cols-[0.8fr,1.2fr]">
        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-lg font-semibold text-white">Create Exam</p>
                    <p class="mt-2 text-sm text-slate-300">Start a new exam shell with brand colors, activation status, and positioning copy.</p>
                </div>
                <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">Foundation</span>
            </div>

            <form method="POST" action="{{ route('admin.exams.store') }}" class="mt-5 space-y-4">
                @csrf
                <input class="admin-input" name="name" placeholder="Exam name" required>
                <input class="admin-input" name="slug" placeholder="exam-slug">
                <input class="admin-input" name="code" placeholder="EXAM-CODE">
                <textarea class="admin-input min-h-28" name="description" placeholder="Short exam description"></textarea>
                <textarea class="admin-input min-h-24" name="highlights" placeholder="Highlights, one per line"></textarea>
                <div class="grid grid-cols-2 gap-3">
                    <input class="admin-input" name="theme_color" placeholder="#f97316">
                    <input class="admin-input" name="accent_color" placeholder="#22c55e">
                </div>
                <select class="admin-input" name="question_option_count" required>
                    <option value="4">4 options per question</option>
                    <option value="5">5 options per question</option>
                </select>
                <select class="admin-input" name="status">
                    <option value="active">Active</option>
                    <option value="draft">Draft</option>
                    <option value="archived">Archived</option>
                </select>
                <button class="primary-cta w-full justify-center">Save Exam</button>
            </form>
        </section>

        <section class="space-y-6">
            <section class="admin-card">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-lg font-semibold text-white">Exam Catalog</p>
                        <p class="mt-2 text-sm text-slate-300">Switch between exams to manage subjects, topics, and the structural setup used across pricing and question bank.</p>
                    </div>
                    <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">{{ $exams->count() }} total</span>
                </div>

                @if ($exams->isEmpty())
                    <div class="mt-5 rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                        <p class="text-sm font-semibold text-white">No exams configured yet</p>
                        <p class="mt-2 text-sm text-slate-300">Create your first exam from the left panel. Once created, this workspace will unlock subject and topic management.</p>
                    </div>
                @else
                    <div class="mt-5 grid gap-4 xl:grid-cols-2">
                        @foreach ($exams as $exam)
                            <a
                                href="{{ route('admin.exams.index', ['exam' => $exam->id]) }}"
                                class="rounded-[26px] border p-5 transition hover:border-orange-400/30 hover:bg-white/10 {{ $selectedExam?->id === $exam->id ? 'border-orange-400/35 bg-white/10' : 'border-white/8 bg-white/5' }}"
                            >
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <p class="text-base font-semibold text-white">{{ $exam->name }}</p>
                                        <p class="mt-2 text-xs text-slate-400">{{ $exam->description ?: 'No description added yet.' }}</p>
                                    </div>
                                    <span class="rounded-full px-3 py-1 text-[10px] uppercase tracking-[0.2em] {{ $selectedExam?->id === $exam->id ? 'bg-orange-500/20 text-orange-200' : 'bg-white/6 text-slate-200' }}">
                                        {{ $exam->status }}
                                    </span>
                                </div>
                                <div class="mt-4 grid grid-cols-4 gap-3 text-xs text-slate-300">
                                    <div>
                                        <p class="text-slate-400">Subjects</p>
                                        <p class="mt-1 text-sm font-semibold text-white">{{ $exam->subjects_count }}</p>
                                    </div>
                                    <div>
                                        <p class="text-slate-400">Questions</p>
                                        <p class="mt-1 text-sm font-semibold text-white">{{ $exam->questions_count }}</p>
                                    </div>
                                    <div>
                                        <p class="text-slate-400">Mocks</p>
                                        <p class="mt-1 text-sm font-semibold text-white">{{ $exam->mock_tests_count }}</p>
                                    </div>
                                    <div>
                                        <p class="text-slate-400">Plans</p>
                                        <p class="mt-1 text-sm font-semibold text-white">{{ $exam->pricing_plans_count }}</p>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>

            @if ($selectedExam)
                <section class="admin-card">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                        <div>
                            <p class="text-lg font-semibold text-white">{{ $selectedExam->name }} Workspace</p>
                            <p class="mt-2 text-sm text-slate-300">Edit exam metadata, then keep subjects and topics structured so downstream modules stay clean.</p>
                        </div>
                        <form method="POST" action="{{ route('admin.exams.destroy', $selectedExam) }}" onsubmit="return confirm('Delete this exam and all linked subjects, topics, questions, mocks, and plans?')" class="shrink-0">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="secondary-cta">Delete Exam</button>
                        </form>
                    </div>

                    <div class="mt-5 grid gap-4 md:grid-cols-4">
                        <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Subjects</p>
                            <p class="mt-2 text-2xl font-semibold text-white">{{ $selectedExam->subjects_count }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Questions</p>
                            <p class="mt-2 text-2xl font-semibold text-white">{{ $selectedExam->questions_count }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Mocks</p>
                            <p class="mt-2 text-2xl font-semibold text-white">{{ $selectedExam->mock_tests_count }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Plans</p>
                            <p class="mt-2 text-2xl font-semibold text-white">{{ $selectedExam->pricing_plans_count }}</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.exams.update', $selectedExam) }}" class="mt-5 grid gap-4 xl:grid-cols-[1fr,1fr]">
                        @csrf
                        @method('PUT')
                        <div class="space-y-4">
                            <input class="admin-input" name="name" value="{{ $selectedExam->name }}" required>
                            <input class="admin-input" name="slug" value="{{ $selectedExam->slug }}" placeholder="exam-slug">
                            <input class="admin-input" name="code" value="{{ $selectedExam->code }}" placeholder="EXAM-CODE">
                            <select class="admin-input" name="status" required>
                                @foreach (['active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived'] as $value => $label)
                                    <option value="{{ $value }}" @selected($selectedExam->status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="space-y-4">
                            <textarea class="admin-input min-h-28" name="description" placeholder="Short exam description">{{ $selectedExam->description }}</textarea>
                            <textarea class="admin-input min-h-24" name="highlights" placeholder="Highlights, one per line">{{ implode(PHP_EOL, $selectedExam->highlights ?? []) }}</textarea>
                            <div class="grid grid-cols-2 gap-3">
                                <input class="admin-input" name="theme_color" value="{{ $selectedExam->theme_color }}" placeholder="#f97316">
                                <input class="admin-input" name="accent_color" value="{{ $selectedExam->accent_color }}" placeholder="#22c55e">
                            </div>
                            <select class="admin-input" name="question_option_count" required>
                                <option value="4" @selected((int) ($selectedExam->settings['question_option_count'] ?? 4) === 4)>4 options per question</option>
                                <option value="5" @selected((int) ($selectedExam->settings['question_option_count'] ?? 4) === 5)>5 options per question</option>
                            </select>
                        </div>
                        <div class="xl:col-span-2">
                            <button class="primary-cta">Update Exam</button>
                        </div>
                    </form>
                </section>

                <section class="grid gap-6 xl:grid-cols-[0.7fr,1.3fr]">
                    <section class="admin-card">
                        <p class="text-lg font-semibold text-white">Step 2: Add Subject Inside {{ $selectedExam->name }}</p>
                        <p class="mt-2 text-sm text-slate-300">Subjects are created under the selected exam only. Each subject added here will belong to {{ $selectedExam->name }} and power its question bank, mocks, analytics, and pricing filters.</p>

                        <form method="POST" action="{{ route('admin.exams.subjects.store', $selectedExam) }}" class="mt-5 space-y-4">
                            @csrf
                            <input class="admin-input" name="name" placeholder="Subject name" required>
                            <input class="admin-input" name="slug" placeholder="subject-slug">
                            <div class="grid grid-cols-2 gap-3">
                                <select class="admin-input" name="icon">
                                    @foreach ($iconOptions as $iconValue => $iconLabel)
                                        <option value="{{ $iconValue }}">{{ $iconLabel }}</option>
                                    @endforeach
                                </select>
                                <input class="admin-input" name="sort_order" type="number" min="0" max="255" placeholder="Sort order">
                            </div>
                            <button class="primary-cta w-full justify-center">Add Subject</button>
                        </form>
                    </section>

                    <section class="admin-card">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-lg font-semibold text-white">Subjects</p>
                                <p class="mt-2 text-sm text-slate-300">Each subject acts as a parent bucket. Topics are now managed from the dedicated Topics module so this exam page stays shorter and faster to scan.</p>
                            </div>
                            <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">{{ $selectedExam->subjects->count() }} subjects</span>
                        </div>

                        @if ($selectedExam->subjects->isEmpty())
                            <div class="mt-5 rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                                <p class="text-sm font-semibold text-white">No subjects yet</p>
                                <p class="mt-2 text-sm text-slate-300">Create the first subject from the left panel. Topic management opens as soon as at least one subject exists.</p>
                            </div>
                        @else
                            <div class="mt-5 space-y-5">
                                @foreach ($selectedExam->subjects as $subject)
                                    <article class="rounded-[28px] border border-white/8 bg-white/5 p-5">
                                        <div class="flex flex-col gap-5 2xl:flex-row 2xl:items-start">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <p class="text-base font-semibold text-white">{{ $subject->name }}</p>
                                                    <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">{{ $subject->icon }}</span>
                                                    <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">Sort {{ $subject->sort_order }}</span>
                                                </div>
                                                <div class="mt-3 grid gap-3 md:grid-cols-2">
                                                    <div class="rounded-2xl border border-white/8 bg-slate-950/25 p-4">
                                                        <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Topic count</p>
                                                        <p class="mt-2 text-xl font-semibold text-white">{{ $subject->topics_count }}</p>
                                                    </div>
                                                    <div class="rounded-2xl border border-white/8 bg-slate-950/25 p-4">
                                                        <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Question count</p>
                                                        <p class="mt-2 text-xl font-semibold text-white">{{ $subject->questions_count }}</p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="w-full max-w-[380px] shrink-0 space-y-4">
                                                <form method="POST" action="{{ route('admin.subjects.update', $subject) }}" class="rounded-[24px] border border-white/8 bg-slate-950/25 p-4">
                                                    @csrf
                                                    @method('PUT')
                                                    <p class="text-sm font-semibold text-white">Edit Subject</p>
                                                    <div class="mt-4 space-y-3">
                                                        <input class="admin-input" name="name" value="{{ $subject->name }}" required>
                                                        <input class="admin-input" name="slug" value="{{ $subject->slug }}" placeholder="subject-slug">
                                                        <div class="grid grid-cols-2 gap-3">
                                                            <select class="admin-input" name="icon">
                                                                @foreach ($iconOptions as $iconValue => $iconLabel)
                                                                    <option value="{{ $iconValue }}" @selected($subject->icon === $iconValue)>{{ $iconLabel }}</option>
                                                                @endforeach
                                                            </select>
                                                            <input class="admin-input" name="sort_order" type="number" min="0" max="255" value="{{ $subject->sort_order }}">
                                                        </div>
                                                        <div class="flex items-center justify-between gap-3">
                                                            <button class="secondary-cta" type="submit">Save Subject</button>
                                                        </div>
                                                    </div>
                                                </form>

                                                <div class="rounded-[24px] border border-white/8 bg-slate-950/25 p-4">
                                                    <p class="text-sm font-semibold text-white">Topic controls moved</p>
                                                    <p class="mt-2 text-sm text-slate-300">Use the dedicated Topics module for hierarchy, flags, subtopics, and subject moves without making this exam page too long.</p>
                                                    <a href="{{ route('admin.topics.index', ['exam_id' => $selectedExam->id, 'subject_id' => $subject->id]) }}" class="primary-cta mt-4">Manage Topics</a>
                                                </div>

                                                <form method="POST" action="{{ route('admin.subjects.destroy', $subject) }}" onsubmit="return confirm('Delete this subject and all linked topics/questions?')" class="rounded-[24px] border border-rose-400/15 bg-rose-500/5 p-4">
                                                    @csrf
                                                    @method('DELETE')
                                                    <p class="text-sm font-semibold text-white">Danger zone</p>
                                                    <p class="mt-2 text-sm text-slate-300">Removing a subject also clears dependent topics and mapped questions for this exam.</p>
                                                    <button class="secondary-cta mt-4" type="submit">Delete Subject</button>
                                                </form>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </section>
                </section>
            @endif
        </section>
    </div>
</x-layouts.admin>
