<x-layouts.admin title="Exam Management" eyebrow="Catalog" heading="Exam management" subheading="Create scalable exam structures, keep multiple exam packs active, and control how students enter the product.">
    <div class="grid gap-6 xl:grid-cols-[0.8fr,1.2fr]">
        <section class="admin-card">
            <p class="text-lg font-semibold text-white">Create Exam</p>
            <form method="POST" action="{{ route('admin.exams.store') }}" class="mt-5 space-y-4">
                @csrf
                <input class="admin-input" name="name" placeholder="Exam name" required>
                <input class="admin-input" name="slug" placeholder="exam-slug" required>
                <input class="admin-input" name="code" placeholder="EXAM-CODE">
                <textarea class="admin-input min-h-28" name="description" placeholder="Short exam description"></textarea>
                <div class="grid grid-cols-2 gap-3">
                    <input class="admin-input" name="theme_color" placeholder="#f97316">
                    <input class="admin-input" name="accent_color" placeholder="#22c55e">
                </div>
                <button class="primary-cta w-full justify-center">Save Exam</button>
            </form>
        </section>

        <section class="admin-card">
            @if ($exams->isEmpty())
                <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                    <p class="text-sm font-semibold text-white">No exams configured yet</p>
                    <p class="mt-2 text-sm text-slate-300">Create your first exam here. Subjects, topics, pricing packs, and question mapping will attach to this structure.</p>
                </div>
            @else
                <table class="admin-table w-full">
                    <thead>
                        <tr>
                            <th>Exam</th>
                            <th>Code</th>
                            <th>Subjects</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($exams as $exam)
                            <tr class="border-t border-white/6">
                                <td>
                                    <p class="font-medium text-white">{{ $exam->name }}</p>
                                    <p class="mt-1 text-xs text-slate-400">{{ $exam->description ?: 'No description added yet.' }}</p>
                                </td>
                                <td>{{ $exam->code ?: 'Not set' }}</td>
                                <td>{{ $exam->subjects_count }}</td>
                                <td>
                                    <span class="rounded-full bg-emerald-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-emerald-200">{{ $exam->status }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.admin>
