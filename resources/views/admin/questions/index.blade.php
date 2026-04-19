<x-layouts.admin title="Question Bank" eyebrow="Content" heading="Question bank" subheading="Search, mapping, quality checks, usage signals, aur editorial review ko ek single workspace me combine karo.">
    @php
        $createActionParams = array_filter([
            'create' => 1,
            'exam_id' => $filters['exam_id'] ?? null,
            'subject_id' => $filters['subject_id'] ?? null,
            'topic_id' => $filters['topic_id'] ?? null,
        ], fn ($value) => filled($value));

        $listParams = array_filter(request()->except(['create', 'edit', 'page']), fn ($value) => filled($value) || $value === '0');

        $activeQuestion = $editQuestion;
        $formAction = $activeQuestion ? route('admin.questions.update', $activeQuestion) : route('admin.questions.store');
    @endphp

    @php
        $viewErrors = $errors ?? new \Illuminate\Support\ViewErrorBag();
    @endphp

    @if ($viewErrors->any())
        <div class="mb-6 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
            <ul class="space-y-1">
                @foreach ($viewErrors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="admin-card question-bank-filter-card">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Question Filters</h3>
                <p class="muted">Search, mapping aur quality views ko combine karke question bank ko fast editorial mode me narrow karo.</p>
            </div>
            <div class="admin-inline compact question-bank-head-actions">
                @if (Route::has('admin.audit.index'))
                    <a class="btn ghost" href="{{ route('admin.audit.index') }}">Audit Logs</a>
                @endif
                <a class="btn ghost" href="{{ route('admin.question-imports.index') }}">Bulk Upload</a>
                @if ($showCreateForm)
                    <a class="btn" href="{{ route('admin.questions.index', $listParams) }}">Back to List</a>
                @else
                    <a class="btn" href="{{ route('admin.questions.index', $createActionParams) }}">Create Question</a>
                @endif
            </div>
        </div>

        <form method="GET" action="{{ route('admin.questions.index') }}" class="question-bank-filter-grid">
            <label class="admin-filter-field admin-filter-grow">
                <span>Search</span>
                <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Question text, source, topic, ID">
            </label>
            <label class="admin-filter-field">
                <span>Exam</span>
                <select name="exam_id">
                    <option value="">All</option>
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}" @selected((string) ($filters['exam_id'] ?? '') === (string) $exam->id)>{{ $exam->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Subject</span>
                <select name="subject_id">
                    <option value="">All</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected((string) ($filters['subject_id'] ?? '') === (string) $subject->id)>{{ $subject->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Topic</span>
                <select name="topic_id">
                    <option value="">All</option>
                    @foreach ($topics as $topic)
                        <option value="{{ $topic->id }}" @selected((string) ($filters['topic_id'] ?? '') === (string) $topic->id)>{{ $topic->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Difficulty</span>
                <select name="difficulty">
                    <option value="">All</option>
                    @foreach (['easy', 'medium', 'hard'] as $difficulty)
                        <option value="{{ $difficulty }}" @selected(($filters['difficulty'] ?? '') === $difficulty)>{{ ucfirst($difficulty) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Status</span>
                <select name="status">
                    <option value="">All</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                </select>
            </label>
            <label class="admin-filter-field">
                <span>View</span>
                <select name="view">
                    <option value="all" @selected(($filters['view'] ?? 'all') === 'all')>All Questions</option>
                    <option value="missing_explanations" @selected(($filters['view'] ?? '') === 'missing_explanations')>Missing Explanations</option>
                    <option value="overused" @selected(($filters['view'] ?? '') === 'overused')>Overused</option>
                    <option value="underused" @selected(($filters['view'] ?? '') === 'underused')>Underused</option>
                    <option value="low_accuracy" @selected(($filters['view'] ?? '') === 'low_accuracy')>Low Accuracy</option>
                    <option value="broken" @selected(($filters['view'] ?? '') === 'broken')>Broken</option>
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Sort</span>
                <select name="sort">
                    <option value="latest" @selected(($filters['sort'] ?? 'latest') === 'latest')>Latest</option>
                    <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Oldest</option>
                    <option value="most_used" @selected(($filters['sort'] ?? '') === 'most_used')>Most Used</option>
                    <option value="least_used" @selected(($filters['sort'] ?? '') === 'least_used')>Least Used</option>
                    <option value="low_accuracy" @selected(($filters['sort'] ?? '') === 'low_accuracy')>Low Accuracy</option>
                </select>
            </label>
            <div class="question-bank-filter-actions">
                <div class="admin-filter-hint">Question bank ko quality, usage aur mapping health ke saath review karo.</div>
                <div class="admin-inline compact">
                    <button class="btn" type="submit">Apply Filters</button>
                    <a class="btn ghost" href="{{ route('admin.questions.index') }}">Reset</a>
                </div>
            </div>
        </form>
    </div>

    @if ($showCreateForm)
        <div class="admin-card question-bank-edit-card" style="margin-top:18px;">
            <div class="admin-section-head">
                <div class="admin-section-copy">
                    <h3>{{ $activeQuestion ? 'Edit Question' : 'Create Question' }}</h3>
                    <p class="muted">
                        {{ $activeQuestion ? 'Existing question ko safely update karo. Duplicate protection yahan bhi active hai.' : 'Question add form sirf create action par open hota hai, taaki list default screen par clean rahe.' }}
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ $formAction }}" class="question-bank-form-grid">
                @csrf
                @if ($activeQuestion)
                    @method('PUT')
                @endif

                <label class="admin-filter-field">
                    <span>Exam</span>
                    <select name="exam_id" required>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) old('exam_id', $activeQuestion?->exam_id ?? ($selectedExam?->id)) === (string) $exam->id)>{{ $exam->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Subject</span>
                    <select name="subject_id" required>
                        <option value="">Select subject</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected((string) old('subject_id', $activeQuestion?->subject_id) === (string) $subject->id)>{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Topic</span>
                    <select name="topic_id">
                        <option value="">Select topic</option>
                        @foreach ($topics as $topic)
                            <option value="{{ $topic->id }}" @selected((string) old('topic_id', $activeQuestion?->topic_id) === (string) $topic->id)>{{ $topic->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Difficulty</span>
                    <select name="difficulty">
                        @foreach (['easy', 'medium', 'hard'] as $difficulty)
                            <option value="{{ $difficulty }}" @selected(old('difficulty', $activeQuestion?->difficulty ?? 'medium') === $difficulty)>{{ ucfirst($difficulty) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Question Type</span>
                    <select name="question_type">
                        @foreach (['mcq' => 'MCQ'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('question_type', $activeQuestion?->question_type ?? 'mcq') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Language</span>
                    <select name="language">
                        @foreach (['english', 'hindi', 'hinglish'] as $language)
                            <option value="{{ $language }}" @selected(old('language', $activeQuestion?->language ?? 'english') === $language)>{{ ucfirst($language) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field admin-filter-grow question-bank-form-span">
                    <span>Question Text</span>
                    <textarea name="question_text" rows="4" placeholder="Question statement" required>{{ old('question_text', $activeQuestion?->question_text) }}</textarea>
                </label>
                <label class="admin-filter-field">
                    <span>Source</span>
                    <input type="text" name="source_name" value="{{ old('source_name', $activeQuestion?->source_name) }}" placeholder="Source or editorial note">
                </label>
                <label class="admin-filter-field admin-filter-grow question-bank-form-span">
                    <span>Explanation</span>
                    <textarea name="explanation" rows="4" placeholder="Explanation">{{ old('explanation', $activeQuestion?->explanation) }}</textarea>
                </label>

                @php
                    $optionMap = collect($activeQuestion?->options ?? [])->keyBy('option_key');
                @endphp
                @foreach (['a', 'b', 'c', 'd', 'e'] as $optionKey)
                    <label class="admin-filter-field">
                        <span>Option {{ strtoupper($optionKey) }}{{ $optionKey === 'e' ? ' (Optional)' : '' }}</span>
                        <input type="text" name="option_{{ $optionKey }}" value="{{ old('option_'.$optionKey, $optionMap[strtoupper($optionKey)]->option_text ?? '') }}" {{ $optionKey !== 'e' ? 'required' : '' }}>
                    </label>
                @endforeach

                <label class="admin-filter-field">
                    <span>Correct Option</span>
                    <select name="correct_option">
                        @foreach (['A', 'B', 'C', 'D', 'E'] as $optionKey)
                            <option value="{{ $optionKey }}" @selected(old('correct_option', optional($optionMap->firstWhere('is_correct', true))->option_key ?? 'A') === $optionKey)>Correct option {{ $optionKey }}</option>
                        @endforeach
                    </select>
                </label>

                @if ($activeQuestion)
                    <label class="admin-filter-field">
                        <span>Status</span>
                        <select name="is_active">
                            <option value="1" @selected((string) old('is_active', $activeQuestion->is_active ? '1' : '0') === '1')>Active</option>
                            <option value="0" @selected((string) old('is_active', $activeQuestion->is_active ? '1' : '0') === '0')>Inactive</option>
                        </select>
                    </label>
                @endif

                <div class="question-bank-filter-actions question-bank-form-actions">
                    <div class="admin-filter-hint">Option E optional hai. Same exam aur subject me duplicate question auto-block ho jayega.</div>
                    <div class="admin-inline compact">
                        <button class="btn" type="submit">{{ $activeQuestion ? 'Update Question' : 'Add Question' }}</button>
                        <a class="btn ghost" href="{{ route('admin.questions.index', $listParams) }}">Cancel</a>
                    </div>
                </div>
            </form>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.questions.bulk-status') }}" class="admin-card question-bank-main" style="margin-top:18px;">
        @csrf
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Question List</h3>
                <p class="muted">Desktop view me question text full width par readable hona chahiye, isliye yeh surface primary editorial review area hai.</p>
            </div>
            <div class="admin-chip-grid question-bank-summary">
                <div class="admin-chip-tile"><strong>{{ $questions->total() }}</strong><span class="muted">Questions matched</span></div>
                <div class="admin-chip-tile"><strong>{{ $counts['missing_explanations'] ?? 0 }}</strong><span class="muted">Missing explanations</span></div>
                <div class="admin-chip-tile"><strong>{{ $questions->getCollection()->sum('usage_count') }}</strong><span class="muted">Usage in current view</span></div>
            </div>
        </div>

        <div class="admin-form-actions question-bank-toolbar">
            <div class="admin-table-actions">
                <button class="btn ghost small" type="submit" name="is_active" value="1">Activate Selected</button>
                <button class="btn ghost small" type="submit" name="is_active" value="0">Deactivate Selected</button>
            </div>
            <div class="admin-inline compact question-bank-export-actions">
                <a class="btn ghost" href="{{ route('admin.questions.export', array_merge(request()->except('page'), ['format' => 'csv'])) }}">Export CSV</a>
                <a class="btn ghost" href="{{ route('admin.questions.export', array_merge(request()->except('page'), ['format' => 'excel'])) }}">Export Excel</a>
                <a class="btn ghost" href="{{ route('admin.questions.export', array_merge(request()->except('page'), ['format' => 'pdf'])) }}">Export PDF View</a>
            </div>
        </div>

        <div class="admin-table-wrap">
            <table class="admin-table question-bank-table">
                <thead>
                    <tr>
                        <th><input type="checkbox" onclick="document.querySelectorAll('[data-question-check]').forEach(el => el.checked = this.checked)"></th>
                        <th>Question</th>
                        <th>Meta</th>
                        <th>Usage</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($questions as $question)
                        <tr>
                            <td><input type="checkbox" name="ids[]" value="{{ $question->id }}" data-question-check></td>
                            <td>
                                <strong>#{{ $question->id }}</strong>
                                <div class="question-bank-copy">{{ $question->question_text }}</div>
                                <div class="list-meta">
                                    {{ $question->exam?->name ?: 'No exam' }} | {{ $question->subject?->name ?: 'No subject' }} | {{ $question->topic?->parent?->name ?: ($question->topic?->name ?: 'No topic') }}{{ $question->topic?->parent ? ' | ' . $question->topic?->name : '' }}
                                </div>
                            </td>
                            <td>
                                <div class="list-meta">{{ ucfirst($question->difficulty) }} | {{ strtoupper($question->question_type) }}</div>
                                <div class="list-meta">{{ $question->is_active ? 'Active' : 'Inactive' }} | Source {{ $question->source_name ?: 'N/A' }}</div>
                                <div class="list-meta">{{ filled($question->explanation) ? 'Has explanation' : 'Missing explanation' }}</div>
                            </td>
                            <td>
                                <div>{{ $question->usage_count }} uses</div>
                                <div class="list-meta">{{ $question->attempt_count }} attempts</div>
                                <div class="list-meta">{{ $question->accuracy_pct ?? 'Data building...' }}% accuracy</div>
                            </td>
                            <td>
                                <div class="admin-table-actions">
                                    <a class="btn ghost small" href="{{ route('admin.questions.index', array_merge(request()->except('page'), ['edit' => $question->id, 'create' => 1, 'exam_id' => $question->exam_id])) }}">Edit</a>
                                    <button class="btn ghost small" type="submit" form="delete-question-{{ $question->id }}">Delete</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <div class="admin-empty">
                                    <strong>No questions matched.</strong>
                                    <span class="muted">Filters reset karo ya naya question add karke bank populate karo.</span>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="admin-pagination">{{ $questions->links() }}</div>
    </form>

    @foreach ($questions as $question)
        <form id="delete-question-{{ $question->id }}" method="POST" action="{{ route('admin.questions.destroy', $question) }}" style="display:none;">
            @csrf
            @method('DELETE')
        </form>
    @endforeach
</x-layouts.admin>
