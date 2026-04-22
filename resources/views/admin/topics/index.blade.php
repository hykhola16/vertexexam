<x-layouts.admin title="Topics" eyebrow="Taxonomy" heading="Topic management" subheading="Weak-topic detection, adaptive practice, revision scheduling, aur question discoverability isi hierarchy par depend karte hain.">
    @php
        $selectedExamId = (string) ($filters['exam_id'] ?? old('exam_id', ''));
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
        <form method="GET" action="{{ route('admin.topics.index') }}" class="question-bank-filter-grid">
            <label class="admin-filter-field admin-filter-grow">
                <span>Search</span>
                <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Topic, subtopic ya subject">
            </label>
            <label class="admin-filter-field">
                <span>Exam</span>
                <select name="exam_id">
                    <option value="">All</option>
                    @foreach ($options['exams'] as $exam)
                        <option value="{{ $exam->id }}" @selected((string) ($filters['exam_id'] ?? '') === (string) $exam->id)>{{ $exam->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Subject</span>
                <select name="subject_id">
                    <option value="">All</option>
                    @foreach ($options['subjects'] as $subject)
                        <option value="{{ $subject->id }}" @selected((string) ($filters['subject_id'] ?? '') === (string) $subject->id)>{{ $subject->name }}</option>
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
                <span>Difficulty</span>
                <select name="difficulty_baseline">
                    <option value="">All</option>
                    @foreach (['easy', 'medium', 'hard'] as $difficulty)
                        <option value="{{ $difficulty }}" @selected(($filters['difficulty_baseline'] ?? '') === $difficulty)>{{ ucfirst($difficulty) }}</option>
                    @endforeach
                </select>
            </label>
            <div class="question-bank-filter-actions">
                <div class="admin-filter-hint">Topic planner, practice selection, aur analytics quality ko filter context ke saath review karo.</div>
                <div class="admin-inline compact">
                    <button class="btn" type="submit">Apply Filters</button>
                    <a class="btn ghost" href="{{ route('admin.topics.index') }}">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <div class="admin-control-grid" style="margin-top:18px;">
        <div class="admin-card admin-control-main">
            <div class="admin-section-head">
                <div class="admin-section-copy">
                    <h3>Topic Hierarchy</h3>
                    <p class="muted">Weak-topic detection, practice selection aur revision scheduling isi layer par depend karte hain.</p>
                </div>
                <div class="admin-chip-grid" style="min-width:min(100%, 360px);">
                    <div class="admin-chip-tile"><strong>{{ $topics->total() }}</strong><span class="muted">Topics matched</span></div>
                    <div class="admin-chip-tile"><strong>{{ $topics->getCollection()->sum('total_subtopics') }}</strong><span class="muted">Subtopics linked</span></div>
                    <div class="admin-chip-tile"><strong>{{ $topics->getCollection()->sum('total_questions') }}</strong><span class="muted">Questions linked</span></div>
                </div>
            </div>

            <form id="topic-bulk-form" method="POST" action="{{ route('admin.topics.bulk') }}" class="question-bank-edit-card" style="margin-bottom:18px;">
                @csrf
                <div class="admin-section-copy">
                    <h3>Bulk Actions</h3>
                    <p class="muted">Topic moves aur status updates ko grouped mode me safely run karo.</p>
                </div>
                <div class="question-bank-form-grid" style="margin-top:18px;">
                    <label class="admin-filter-field">
                        <span>Bulk Action</span>
                        <select name="bulk_action">
                            <option value="activate">Activate</option>
                            <option value="deactivate">Deactivate</option>
                            <option value="move_subject">Move Subject</option>
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Target Subject</span>
                        <select name="target_subject_id">
                            <option value="">Select</option>
                            @foreach ($options['subjects'] as $subject)
                                <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="question-bank-filter-actions question-bank-form-actions">
                        <div class="admin-filter-hint">Move subject sirf same exam ke andar allow hota hai, taaki question mappings safe rahen.</div>
                        <div class="admin-inline compact">
                            <button class="btn" type="submit">Run Bulk Action</button>
                        </div>
                    </div>
                </div>
            </form>

            <div class="admin-table-wrap">
                <table class="admin-table question-bank-table">
                    <thead>
                        <tr>
                            <th></th>
                            <th>Topic</th>
                            <th>Flags</th>
                            <th>Counts</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($topics as $topic)
                            <tr>
                                <td><input type="checkbox" name="topic_ids[]" form="topic-bulk-form" value="{{ $topic->id }}"></td>
                                <td>
                                    <strong>{{ $topic->name }}</strong>
                                    <div class="list-meta">{{ $topic->subject?->name }} | {{ ucfirst($topic->difficulty_baseline) }}</div>
                                    <div class="list-meta">Order {{ $topic->display_order }} | Ideal {{ $topic->ideal_question_count }} questions | Avg accuracy {{ $topic->avg_accuracy ?? 'Data building...' }}</div>
                                    @if (($subtopicsByTopic[$topic->id] ?? collect())->count())
                                        <div class="list-meta">Subtopics: {{ ($subtopicsByTopic[$topic->id] ?? collect())->pluck('name')->join(', ') }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="list-meta">Planner {{ $topic->planner_enabled ? 'on' : 'off' }} | Practice {{ $topic->practice_enabled ? 'on' : 'off' }}</div>
                                    <div class="list-meta">Revision {{ $topic->revision_enabled ? 'on' : 'off' }} | Mock {{ $topic->mock_enabled ? 'on' : 'off' }}</div>
                                    <div class="list-meta">{{ $topic->is_active ? 'Active' : 'Inactive' }}</div>
                                </td>
                                <td>
                                    <div>{{ $topic->total_subtopics }} subtopics</div>
                                    <div class="list-meta">{{ $topic->total_questions }} questions</div>
                                </td>
                                <td>
                                    <div class="admin-table-actions">
                                        <a class="btn ghost small" href="{{ route('admin.topics.index', ['exam_id' => $filters['exam_id'] ?? '', 'edit' => $topic->id]) }}">Edit</a>
                                        <a class="btn ghost small" href="{{ route('admin.questions.index', ['exam_id' => $filters['exam_id'] ?? '', 'topic_id' => $topic->id]) }}">Questions</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="admin-empty">
                                        <strong>No topics matched.</strong>
                                        <span class="muted">Subject filter reset karo ya first topic create karo.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-pagination">{{ $topics->links() }}</div>
        </div>

        <div class="admin-control-side">
            <div class="admin-card">
                <div class="admin-section-copy">
                    <h3>{{ $editingTopic ? 'Edit Topic' : 'Create Topic' }}</h3>
                    <p class="muted">Topic structure ko clean rakhna question bank, revision aur analytics sabke liye important hai.</p>
                </div>

                <form method="POST" action="{{ $editingTopic ? route('admin.topics.update', $editingTopic) : route('admin.topics.store') }}" class="question-bank-form-grid" style="margin-top:18px;">
                    @csrf
                    @if ($editingTopic)
                        @method('PUT')
                    @endif

                    <label class="admin-filter-field">
                        <span>Exam</span>
                        <select id="topic-exam-select" name="exam_id">
                            <option value="">Select exam first</option>
                            @foreach ($options['exams'] as $exam)
                                <option value="{{ $exam->id }}" @selected($selectedExamId === (string) $exam->id)>{{ $exam->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Subject</span>
                        <select id="topic-subject-select" name="subject_id" required>
                            <option value="">Select</option>
                            @foreach ($options['subjects'] as $subject)
                                <option value="{{ $subject->id }}" @selected((string) old('subject_id', $editingTopic->subject_id ?? ($filters['subject_id'] ?? '')) === (string) $subject->id)>{{ $subject->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Topic Name</span>
                        <input type="text" name="name" value="{{ old('name', $editingTopic->name ?? '') }}" required>
                    </label>
                    <label class="admin-filter-field">
                        <span>Difficulty</span>
                        <select name="difficulty_baseline">
                            @foreach (['easy', 'medium', 'hard'] as $difficulty)
                                <option value="{{ $difficulty }}" @selected(old('difficulty_baseline', $editingTopic->difficulty_baseline ?? 'medium') === $difficulty)>{{ ucfirst($difficulty) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Display Order</span>
                        <input type="number" name="display_order" value="{{ old('display_order', $editingTopic->display_order ?? 0) }}">
                    </label>
                    <label class="admin-filter-field">
                        <span>Priority Score</span>
                        <input type="number" step="0.01" name="priority_score" value="{{ old('priority_score', $editingTopic->priority_score ?? 0) }}">
                    </label>
                    <label class="admin-filter-field">
                        <span>Ideal Question Count</span>
                        <input type="number" min="1" name="ideal_question_count" value="{{ old('ideal_question_count', $editingTopic->ideal_question_count ?? 5) }}">
                    </label>
                    <label class="admin-filter-field">
                        <span>Quick Subtopic</span>
                        <input type="text" name="subtopic_name" value="{{ old('subtopic_name') }}" placeholder="Optional subtopic add">
                    </label>
                    <label class="admin-filter-field">
                        <span>Slug</span>
                        <input type="text" name="slug" value="{{ old('slug', $editingTopic->slug ?? '') }}" placeholder="topic-slug">
                    </label>
                    <label class="admin-filter-field question-bank-form-span">
                        <span>Notes</span>
                        <textarea name="notes" rows="4">{{ old('notes', $editingTopic->notes ?? '') }}</textarea>
                    </label>

                    <div class="question-bank-form-span">
                        <div class="admin-section-copy">
                            <h3>Eligibility Flags</h3>
                            <p class="muted">Topic ko kaunse engines me surface karna hai yahan mark karo.</p>
                        </div>
                        <div class="admin-chip-grid" style="margin-top:14px;">
                            @foreach (['is_active' => 'Active', 'planner_enabled' => 'Planner', 'practice_enabled' => 'Practice', 'revision_enabled' => 'Revision', 'mock_enabled' => 'Mock'] as $field => $label)
                                <label class="checkbox-inline">
                                    <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $editingTopic->{$field} ?? true))> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="question-bank-filter-actions question-bank-form-actions">
                        <div class="admin-filter-hint">Topic hamesha selected exam ke mapped subject ke under create karo.</div>
                        <div class="admin-inline compact">
                            <button class="btn" type="submit">{{ $editingTopic ? 'Update Topic' : 'Create Topic' }}</button>
                            @if ($selectedExamId)
                                <a class="btn ghost" href="{{ route('admin.questions.index', ['exam_id' => $selectedExamId, 'create' => 1]) }}">Next: Add Question</a>
                            @endif
                            @if ($editingTopic)
                                <a class="btn ghost" href="{{ route('admin.topics.index', ['exam_id' => $selectedExamId]) }}">Clear</a>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script id="topic-subject-map" type="application/json">@json($options['subjects_by_exam'] ?? [])</script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var examSelect = document.getElementById('topic-exam-select');
            var subjectSelect = document.getElementById('topic-subject-select');
            var subjectMapNode = document.getElementById('topic-subject-map');

            if (!examSelect || !subjectSelect || !subjectMapNode) {
                return;
            }

            var subjectMap = JSON.parse(subjectMapNode.textContent || '[]');
            var preferredSubject = subjectSelect.value;

            function renderSubjects() {
                var examId = String(examSelect.value || '');
                var options = ['<option value="">Select</option>'];

                subjectMap.forEach(function (row) {
                    if (examId && String(row.exam_id) !== examId) {
                        return;
                    }

                    var selected = String(row.subject_id) === String(preferredSubject || '') ? ' selected' : '';
                    options.push('<option value="' + row.subject_id + '"' + selected + '>' + row.subject_name + '</option>');
                });

                subjectSelect.innerHTML = options.join('');
            }

            examSelect.addEventListener('change', function () {
                preferredSubject = '';
                renderSubjects();
            });

            renderSubjects();
        });
    </script>
</x-layouts.admin>
