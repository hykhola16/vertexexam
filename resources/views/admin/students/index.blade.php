<x-layouts.admin title="Students" eyebrow="Users" heading="Student management" subheading="Track account state, plan assignments, selected exam, and direct access to the learner profile context.">
    <section class="admin-card overflow-hidden">
        @if ($students->isEmpty())
            <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                <p class="text-sm font-semibold text-white">No students yet</p>
                <p class="mt-2 text-sm text-slate-300">Once onboarding starts, student accounts, plans, and activity will appear here for moderation and support.</p>
            </div>
        @else
            <table class="admin-table w-full">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Exam</th>
                        <th>Plan</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($students as $student)
                        <tr class="border-t border-white/6">
                            <td>
                                <p class="font-medium text-white">{{ $student->name }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ $student->email }}</p>
                            </td>
                            <td>{{ $student->exam?->name ?? 'Not set' }}</td>
                            <td><span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-100">{{ $student->plan_type }}</span></td>
                            <td>{{ $student->status }}</td>
                            <td><a class="secondary-cta" href="{{ route('admin.students.show', $student) }}">Open</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-4">{{ $students->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
