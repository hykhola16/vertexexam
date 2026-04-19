<x-layouts.admin title="Question Bank" eyebrow="Content" heading="Question bank" subheading="Maintain multi-exam MCQs with topic mapping, PYQ tags, difficulty, explanation quality, and fast creation flow.">
    <div class="grid gap-6 xl:grid-cols-[0.85fr,1.15fr]">
        <section class="admin-card">
            <p class="text-lg font-semibold text-white">Add Question</p>
            @if ($exams->isEmpty() || $subjects->isEmpty())
                <div class="mt-5 rounded-[24px] border border-dashed border-white/10 bg-white/5 px-5 py-8">
                    <p class="text-sm font-semibold text-white">Question bank is waiting for your catalog setup</p>
                    <p class="mt-2 text-sm text-slate-300">Create an exam first, then add subjects and topics before adding questions. This keeps the bank clean and exam-wise.</p>
                </div>
            @else
                <form method="POST" action="{{ route('admin.questions.store') }}" class="mt-5 space-y-4">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <select class="admin-input" name="exam_id" required>
                            <option value="">Select exam</option>
                            @foreach ($exams as $exam)
                                <option value="{{ $exam->id }}">{{ $exam->name }}</option>
                            @endforeach
                        </select>
                        <select class="admin-input" name="subject_id" required>
                            <option value="">Select subject</option>
                            @foreach ($subjects as $subject)
                                <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <select class="admin-input" name="topic_id">
                        <option value="">Select topic</option>
                        @foreach ($topics as $topic)
                            <option value="{{ $topic->id }}">{{ $topic->name }}</option>
                        @endforeach
                    </select>
                    <textarea class="admin-input min-h-28" name="question_text" placeholder="Question statement" required></textarea>
                    <div class="grid grid-cols-2 gap-3">
                        <select class="admin-input" name="difficulty">
                            <option value="easy">Easy</option>
                            <option value="medium">Medium</option>
                            <option value="hard">Hard</option>
                        </select>
                        <select class="admin-input" name="language">
                            <option value="english">English</option>
                            <option value="hindi">Hindi</option>
                            <option value="hinglish">Hinglish</option>
                        </select>
                    </div>
                    <input class="admin-input" name="option_a" placeholder="Option A" required>
                    <input class="admin-input" name="option_b" placeholder="Option B" required>
                    <input class="admin-input" name="option_c" placeholder="Option C" required>
                    <input class="admin-input" name="option_d" placeholder="Option D" required>
                    <select class="admin-input" name="correct_option">
                        <option value="A">Correct option A</option>
                        <option value="B">Correct option B</option>
                        <option value="C">Correct option C</option>
                        <option value="D">Correct option D</option>
                    </select>
                    <textarea class="admin-input min-h-24" name="explanation" placeholder="Explanation"></textarea>
                    <button class="primary-cta w-full justify-center">Add Question</button>
                </form>
            @endif
        </section>

        <section class="admin-card overflow-hidden">
            @if ($questions->isEmpty())
                <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                    <p class="text-sm font-semibold text-white">No questions in the bank yet</p>
                    <p class="mt-2 text-sm text-slate-300">This table will start filling once your exam catalog and topic structure are ready.</p>
                </div>
            @else
                <table class="admin-table w-full">
                    <thead>
                        <tr>
                            <th>Question</th>
                            <th>Meta</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($questions as $question)
                            <tr class="border-t border-white/6 align-top">
                                <td>
                                    <p class="font-medium text-white">{{ \Illuminate\Support\Str::limit($question->question_text, 100) }}</p>
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        @foreach ($question->options as $option)
                                            <span class="rounded-full bg-white/6 px-3 py-1 text-xs text-slate-200">
                                                {{ $option->option_key }}. {{ \Illuminate\Support\Str::limit($option->option_text, 24) }}
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="text-sm text-slate-300">
                                    <p>{{ $question->exam?->name }}</p>
                                    <p class="mt-1">{{ $question->subject?->name }} @if($question->topic) • {{ $question->topic->name }} @endif</p>
                                    <p class="mt-2 text-xs uppercase tracking-[0.2em] text-orange-200">{{ $question->difficulty }}</p>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="mt-4">{{ $questions->links() }}</div>
            @endif
        </section>
    </div>
</x-layouts.admin>
