<x-layouts.admin title="{{ ($form['mock'] && $form['mock']->exists) ? 'Edit Mock' : 'Create Mock' }}" eyebrow="Testing" heading="{{ ($form['mock'] && $form['mock']->exists) ? 'Mock builder' : 'Create mock' }}" subheading="Mock composition, coverage, fixed question injection, aur preview-before-publish flow ko yahin se control karo.">
    @php
        $mock = $form['mock'];
        $hasPersistedMock = $mock && $mock->exists;
        $config = $form['config'];
        $preview = $form['preview'];
        $previewSignature = $form['preview_signature'];
        $viewErrors = $errors ?? new \Illuminate\Support\ViewErrorBag();
        $topicsBySubject = $form['options']['all_topics_by_subject'] ?? [];
        $subjectMap = $form['options']['subjects_by_exam'] ?? [];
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

    @if (! empty($inlineStatus))
        <div class="mb-6 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
            {{ $inlineStatus }}
        </div>
    @endif

    <form method="POST" action="{{ $hasPersistedMock ? route('admin.mocks.update', $mock) : route('admin.mocks.store') }}">
        @csrf
        @if ($hasPersistedMock)
            @method('PUT')
        @endif
        <input type="hidden" name="preview_signature" value="{{ $previewSignature }}">

        <div class="grid gap-6 xl:grid-cols-12" style="align-items:start;">
            <div class="admin-card xl:col-span-7">
                <h3 style="margin-top:0;">Basic Info</h3>
                <div class="question-bank-form-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));">
                    <label class="admin-filter-field"><span>Mock title</span><input type="text" name="name" value="{{ old('name', $config['name']) }}"></label>
                    <label class="admin-filter-field"><span>Mock code</span><input type="text" name="code" value="{{ old('code', $config['code']) }}"></label>
                    <label class="admin-filter-field"><span>Exam</span><select id="mock-exam-select" name="exam_id"><option value="">Select</option>@foreach($form['options']['exams'] as $exam)<option value="{{ $exam->id }}" @selected((string) old('exam_id', $config['exam_id']) === (string) $exam->id)>{{ $exam->name }}</option>@endforeach</select></label>
                    <label class="admin-filter-field"><span>Type</span><select name="type"><option value="full" @selected(old('type', $config['type']) === 'full')>Full</option><option value="sectional" @selected(old('type', $config['type']) === 'sectional')>Sectional</option></select></label>
                    <label class="admin-filter-field"><span>Section Subject</span><select id="mock-subject-select" name="subject_id"><option value="">Not required for full</option>@foreach($form['options']['subjects'] as $subject)<option value="{{ $subject->id }}" @selected((string) old('subject_id', $config['subject_id']) === (string) $subject->id)>{{ $subject->name }}</option>@endforeach</select></label>
                    <label class="admin-filter-field"><span>Visibility</span><select name="visibility"><option value="all" @selected(old('visibility', $config['visibility']) === 'all')>All</option><option value="trial" @selected(old('visibility', $config['visibility']) === 'trial')>Trial</option><option value="premium" @selected(old('visibility', $config['visibility']) === 'premium')>Premium</option></select></label>
                    <label class="admin-filter-field"><span>Status</span><select name="status"><option value="draft" @selected(old('status', $config['status']) === 'draft')>Draft</option><option value="active" @selected(old('status', $config['status']) === 'active')>Active</option><option value="inactive" @selected(old('status', $config['status']) === 'inactive')>Inactive</option><option value="archived" @selected(old('status', $config['status']) === 'archived')>Archived</option></select></label>
                    <label class="admin-filter-field"><span>Release At</span><input type="datetime-local" name="release_at" value="{{ old('release_at', $config['release_at'] ? \Carbon\Carbon::parse($config['release_at'])->format('Y-m-d\TH:i') : '') }}"></label>
                    <label class="admin-filter-field"><span>Max Attempts</span><input type="number" name="max_attempts" value="{{ old('max_attempts', $config['max_attempts']) }}"></label>
                </div>
                <label class="admin-filter-field question-bank-form-span" style="margin-top:12px;"><span>Description</span><textarea name="description" rows="3">{{ old('description', $config['description']) }}</textarea></label>
            </div>

            <div class="admin-card xl:col-span-5">
                <h3 style="margin-top:0;">Timing & Rules</h3>
                <div class="question-bank-form-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));">
                    <label class="admin-filter-field"><span>Total Questions</span><input type="number" name="total_questions" value="{{ old('total_questions', $config['total_questions']) }}"></label>
                    <label class="admin-filter-field"><span>Duration (minutes)</span><input type="number" name="duration_minutes" value="{{ old('duration_minutes', $config['duration_minutes']) }}"></label>
                    <label class="admin-filter-field"><span>Negative Mark</span><input type="number" step="0.01" name="negative_mark" value="{{ old('negative_mark', $config['negative_mark']) }}"></label>
                    <label class="admin-filter-field"><span>Mark / Question</span><input type="number" step="0.01" name="mark_per_question" value="{{ old('mark_per_question', $config['mark_per_question']) }}"></label>
                    <label class="admin-filter-field"><span>Cooldown Minutes</span><input type="number" name="cooldown_minutes" value="{{ old('cooldown_minutes', $config['cooldown_minutes']) }}"></label>
                </div>
                <div class="admin-inline compact" style="margin-top:12px;flex-wrap:wrap;">
                    <label class="checkbox-inline"><input type="checkbox" name="auto_submit_enabled" value="1" @checked(old('auto_submit_enabled', $config['auto_submit_enabled']))> Auto submit</label>
                    <label class="checkbox-inline"><input type="checkbox" name="pause_allowed" value="1" @checked(old('pause_allowed', $config['pause_allowed']))> Pause allowed</label>
                    <label class="checkbox-inline"><input type="checkbox" name="resume_allowed" value="1" @checked(old('resume_allowed', $config['resume_allowed']))> Resume allowed</label>
                    <label class="checkbox-inline"><input type="checkbox" name="randomize_questions" value="1" @checked(old('randomize_questions', $config['randomize_questions']))> Randomize</label>
                </div>
            </div>

            <div class="admin-card xl:col-span-7">
                <h3 style="margin-top:0;">Coverage & Distribution</h3>
                <div class="question-bank-form-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));">
                    @foreach($form['options']['subjects'] as $subject)
                        <label class="admin-filter-field"><span>{{ $subject->name }} count</span><input type="number" name="subject_distribution[{{ $subject->id }}]" value="{{ old('subject_distribution.' . $subject->id, $config['subject_distribution'][$subject->id] ?? 0) }}"></label>
                    @endforeach
                </div>
                <div class="question-bank-form-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));margin-top:12px;">
                    <label class="admin-filter-field"><span>Easy count</span><input type="number" name="difficulty_distribution[easy]" value="{{ old('difficulty_distribution.easy', $config['difficulty_distribution']['easy']) }}"></label>
                    <label class="admin-filter-field"><span>Medium count</span><input type="number" name="difficulty_distribution[medium]" value="{{ old('difficulty_distribution.medium', $config['difficulty_distribution']['medium']) }}"></label>
                    <label class="admin-filter-field"><span>Hard count</span><input type="number" name="difficulty_distribution[hard]" value="{{ old('difficulty_distribution.hard', $config['difficulty_distribution']['hard']) }}"></label>
                </div>
                <div style="margin-top:12px;">
                    <div class="list-meta" style="margin-bottom:8px;">Subjectwise topic list se choose karo. Topic select karoge to pool unhi topics ke andar restrict ho jayega.</div>
                    <div id="mock-topic-groups" class="space-y-4"></div>
                </div>
                <div style="margin-top:16px;">
                    <label class="admin-filter-field"><span>Fixed Question IDs</span><textarea name="fixed_question_ids" rows="3" placeholder="Example: 12, 45, 89">{{ old('fixed_question_ids', collect($config['fixed_question_ids'] ?? [])->join(', ')) }}</textarea></label>
                    <div class="list-meta" style="margin-top:8px;">Yahan diye gaye valid question IDs definitely mock composition me included rahenge.</div>
                </div>
            </div>

            <div class="admin-card xl:col-span-5">
                <h3 style="margin-top:0;">Adaptive Difficulty</h3>
                <div class="admin-inline compact" style="margin-bottom:12px;"><label class="checkbox-inline"><input type="checkbox" name="adaptive_enabled" value="1" @checked(old('adaptive_enabled', $config['adaptive_enabled']))> Adaptive mode enabled</label></div>
                <div class="question-bank-form-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));">
                    <label class="admin-filter-field"><span>High accuracy threshold</span><input type="number" name="adaptive_high_accuracy_threshold" value="{{ old('adaptive_high_accuracy_threshold', $config['adaptive_high_accuracy_threshold']) }}"></label>
                    <label class="admin-filter-field"><span>Low accuracy threshold</span><input type="number" name="adaptive_low_accuracy_threshold" value="{{ old('adaptive_low_accuracy_threshold', $config['adaptive_low_accuracy_threshold']) }}"></label>
                    <label class="admin-filter-field"><span>Harder push weight</span><input type="number" step="0.1" name="adaptive_harder_push_weight" value="{{ old('adaptive_harder_push_weight', $config['adaptive_harder_push_weight']) }}"></label>
                    <label class="admin-filter-field"><span>Easier fallback weight</span><input type="number" step="0.1" name="adaptive_easier_fallback_weight" value="{{ old('adaptive_easier_fallback_weight', $config['adaptive_easier_fallback_weight']) }}"></label>
                    <label class="admin-filter-field"><span>Previous mock influence</span><input type="number" step="0.1" name="adaptive_previous_mock_influence" value="{{ old('adaptive_previous_mock_influence', $config['adaptive_previous_mock_influence']) }}"></label>
                    <label class="admin-filter-field"><span>Practice accuracy influence</span><input type="number" step="0.1" name="adaptive_practice_accuracy_influence" value="{{ old('adaptive_practice_accuracy_influence', $config['adaptive_practice_accuracy_influence']) }}"></label>
                    <label class="admin-filter-field"><span>Topic mastery influence</span><input type="number" step="0.1" name="adaptive_topic_mastery_influence" value="{{ old('adaptive_topic_mastery_influence', $config['adaptive_topic_mastery_influence']) }}"></label>
                </div>
            </div>

            <div class="admin-card xl:col-span-7">
                <h3 style="margin-top:0;">Validation & Preview</h3>
                <div class="admin-list">
                    <div class="admin-empty"><strong>Pool state</strong><div class="list-meta">{{ ucfirst($preview['state']) }}</div></div>
                    <div class="admin-empty"><strong>Pool total</strong><div class="list-meta">{{ $preview['pool_total'] }}</div></div>
                    <div class="admin-empty"><strong>Pool subject totals</strong><div class="list-meta">{{ json_encode($preview['subject_breakdown']) }}</div></div>
                    <div class="admin-empty"><strong>Pool difficulty totals</strong><div class="list-meta">{{ json_encode($preview['difficulty_breakdown']) }}</div></div>
                    <div class="admin-empty"><strong>Selected total</strong><div class="list-meta">{{ $preview['selected_total'] }}</div></div>
                    <div class="admin-empty"><strong>Selected subjects</strong><div class="list-meta">{{ json_encode($preview['selected_subject_breakdown']) }}</div></div>
                    <div class="admin-empty"><strong>Selected difficulties</strong><div class="list-meta">{{ json_encode($preview['selected_difficulty_breakdown']) }}</div></div>
                    @foreach($preview['messages'] as $message)
                        <div class="admin-empty"><div class="list-meta">{{ $message }}</div></div>
                    @endforeach
                </div>
                <div class="admin-table-wrap" style="margin-top:16px;">
                    <table class="admin-table">
                        <thead><tr><th>#</th><th>Question</th><th>Subject</th><th>Topic</th><th>Difficulty</th></tr></thead>
                        <tbody>
                            @forelse($preview['selected_questions'] as $question)
                                <tr>
                                    <td>{{ $question['position'] }}</td>
                                    <td>{{ \Illuminate\Support\Str::limit($question['question_text'], 110) }}</td>
                                    <td>{{ $question['subject_name'] }}</td>
                                    <td>{{ $question['topic_name'] }}</td>
                                    <td>{{ ucfirst($question['difficulty']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><div class="admin-empty"><strong>No preview questions yet.</strong><span class="muted">Exam aur distribution set karke Preview Mock run karo.</span></div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="admin-inline" style="margin-top:16px;justify-content:space-between;">
                    <div class="muted">Builder fixed `mock_test_questions` composition save karta hai. Student flow compatibility intact rahegi.</div>
                    <div class="admin-inline compact">
                        <button class="btn ghost" type="submit" name="action" value="preview">Preview Mock</button>
                        <button class="btn ghost" type="submit" name="action" value="draft">Save Draft</button>
                        <button class="btn" type="submit" name="action" value="publish">Publish Mock</button>
                        <button class="btn ghost" type="submit" name="action" value="archive">Archive</button>
                    </div>
                </div>
            </div>

            <div class="admin-card xl:col-span-5">
                <h3 style="margin-top:0;">Attempts Summary</h3>
                <div class="admin-list">
                    @forelse($form['attempts'] as $attempt)
                        <div class="list-item"><div><strong>{{ $attempt->name }}</strong><div class="list-meta">{{ $attempt->email }}</div></div><div class="list-meta">{{ ucfirst($attempt->status) }} | {{ $attempt->score ?? '-' }} | {{ $attempt->accuracy ?? '-' }}%</div></div>
                    @empty
                        <div class="admin-empty">Abhi is mock par attempts nahi aaye.</div>
                    @endforelse
                </div>
                <h4 class="admin-section-title" style="margin-top:16px;">Subject Analysis</h4>
                <div class="admin-list">
                    @forelse($form['subject_analysis'] as $row)
                        <div class="list-item"><div><strong>{{ $row->name }}</strong><div class="list-meta">Attempted {{ $row->total_attempted }}</div></div><div class="list-meta">{{ $row->avg_accuracy }}%</div></div>
                    @empty
                        <div class="admin-empty">Analysis data build ho raha hai.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </form>

    <script id="mock-subject-map" type="application/json">@json($subjectMap)</script>
    <script id="mock-topics-map" type="application/json">@json($topicsBySubject)</script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var examSelect = document.getElementById('mock-exam-select');
            var subjectSelect = document.getElementById('mock-subject-select');
            var topicGroups = document.getElementById('mock-topic-groups');
            var subjectMapNode = document.getElementById('mock-subject-map');
            var topicsMapNode = document.getElementById('mock-topics-map');

            if (!examSelect || !subjectSelect || !topicGroups || !subjectMapNode || !topicsMapNode) {
                return;
            }

            var subjectMap = JSON.parse(subjectMapNode.textContent || '[]');
            var topicsBySubject = JSON.parse(topicsMapNode.textContent || '{}');
            var selectedTopics = @json(array_map('intval', old('topic_ids', $config['topic_ids'] ?? [])));
            var preferredSubject = subjectSelect.value;

            function renderSubjects() {
                var examId = String(examSelect.value || '');
                var options = ['<option value="">Not required for full</option>'];

                subjectMap.forEach(function (row) {
                    if (examId && String(row.exam_id) !== examId) {
                        return;
                    }

                    var selected = String(row.id) === String(preferredSubject || '') ? ' selected' : '';
                    options.push('<option value="' + row.id + '"' + selected + '>' + row.name + '</option>');
                });

                subjectSelect.innerHTML = options.join('');
            }

            function renderTopicGroups() {
                var examId = String(examSelect.value || '');
                var groups = [];

                subjectMap.forEach(function (row) {
                    if (examId && String(row.exam_id) !== examId) {
                        return;
                    }

                    var topics = topicsBySubject[String(row.id)] || [];
                    if (!topics.length) {
                        return;
                    }

                    var topicHtml = topics.map(function (topic) {
                        var checked = selectedTopics.includes(Number(topic.id)) ? ' checked' : '';
                        return '<label class="checkbox-inline"><input type="checkbox" name="topic_ids[]" value="' + topic.id + '"' + checked + '> ' + topic.name + '</label>';
                    }).join('');

                    groups.push('<div class="rounded-2xl border border-white/8 bg-white/5 p-4"><div class="text-sm font-semibold text-white">' + row.name + '</div><div class="admin-inline compact" style="margin-top:10px;flex-wrap:wrap;">' + topicHtml + '</div></div>');
                });

                topicGroups.innerHTML = groups.length ? groups.join('') : '<div class="admin-empty"><strong>No topics available.</strong><span class="muted">Select an exam with mapped subjects and topics.</span></div>';
            }

            examSelect.addEventListener('change', function () {
                preferredSubject = '';
                renderSubjects();
                renderTopicGroups();
            });

            renderSubjects();
            renderTopicGroups();
        });
    </script>
</x-layouts.admin>
