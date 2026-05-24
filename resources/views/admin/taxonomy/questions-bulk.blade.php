<x-layouts.admin title="Taxonomy Bulk Questions" eyebrow="Content System" heading="Bulk Question Entry" subheading="Upload exam-wise JSON or CSV, preview rows, fix data errors, and import only valid taxonomy questions.">
    <div class="bulk-entry-page">
        <div class="bulk-entry-grid">
            <section class="admin-card bulk-entry-card">
                <div class="bulk-entry-card__head">
                    <div class="bulk-entry-card__copy">
                        <p class="bulk-entry-card__title">JSON schema</p>
                        <p class="bulk-entry-card__subtitle">Upload questions exam-wise so taxonomy can be matched or auto-created from exam, subject, master topic, and category topic. Optional slug fields can be added when you want exact slug control.</p>
                    </div>
                    <a href="{{ route('admin.taxonomy.categories.index') }}" class="bulk-entry-card__link">Open Categories</a>
                </div>

                <div class="bulk-entry-codebox">
                    <pre><code>{{ $schemaTemplate }}</code></pre>
                </div>

                <div class="bulk-entry-csvbox">
                    <p class="bulk-entry-csvbox__title">CSV header</p>
                    <div class="bulk-entry-csvbox__track">
                        <code>{{ $csvTemplateHeader }}</code>
                    </div>
                </div>

                <div class="bulk-entry-help-grid">
                    @foreach ([
                        'English subject: only English fields allowed. Hindi fields must stay blank.',
                        'Hindi subject: only Hindi fields allowed. English fields must stay blank.',
                        'All other subjects: English and Hindi question, options, and explanation are all required.',
                        'question_uid best format: EXAM-SUBJECT-TOPIC-001. Example: SSC-CGL-GS-CELL-001 or HSSC-GD-HIST-045.',
                        'If exam or topic path does not exist, the importer will create it during final import.',
                        'Same question is skipped automatically if question_uid already exists or the same question text is already stored.',
                        'Preview shows exact row errors so only clean rows are imported.',
                    ] as $rule)
                        <div class="bulk-entry-help-card">{{ $rule }}</div>
                    @endforeach
                </div>
            </section>

            <section class="admin-card bulk-entry-card">
                <div class="bulk-entry-card__head">
                    <div class="bulk-entry-card__copy">
                        <p class="bulk-entry-card__title">Upload &amp; Preview</p>
                        <p class="bulk-entry-card__subtitle">The file is not imported immediately. First a row-by-row preview is generated, then you can edit, delete, and finally import only valid rows.</p>
                    </div>
                </div>

                @if ($errors->any())
                    <div class="bulk-entry-alert bulk-entry-alert--danger">
                        <p class="bulk-entry-alert__title">Upload validation failed.</p>
                        <ul class="bulk-entry-alert__list">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.store') }}" enctype="multipart/form-data" class="bulk-entry-form">
                    @csrf

                    <div class="bulk-entry-mode-grid">
                        <label class="bulk-entry-mode-card">
                            <span class="bulk-entry-mode-card__radio">
                                <input
                                    type="radio"
                                    name="import_mode"
                                    value="questions_only"
                                    class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                                    @checked(old('import_mode', 'questions_only') === 'questions_only')
                                >
                                <span class="bulk-entry-mode-card__title">Questions Only</span>
                            </span>
                            <span class="bulk-entry-mode-card__copy">Preview and import questions into the taxonomy bank only.</span>
                        </label>

                        <label class="bulk-entry-mode-card bulk-entry-mode-card--accent">
                            <span class="bulk-entry-mode-card__radio">
                                <input
                                    type="radio"
                                    name="import_mode"
                                    value="pyq_with_mock"
                                    class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                                    @checked(old('import_mode') === 'pyq_with_mock')
                                >
                                <span class="bulk-entry-mode-card__title">PYQ Import + Auto Mock</span>
                            </span>
                            <span class="bulk-entry-mode-card__copy">After successful import, a fixed-order PYQ mock is also created from the valid rows.</span>
                        </label>
                    </div>

                    <div id="pyq-config-panel" class="bulk-entry-pyq-panel">
                        <div class="bulk-entry-card__head">
                            <div class="bulk-entry-card__copy">
                                <p class="bulk-entry-card__title">PYQ Mock Configuration</p>
                                <p class="bulk-entry-card__subtitle">Every valid row needs a unique <code>question_uid</code>, and all valid rows must belong to one exam only.</p>
                            </div>
                            <div class="bulk-entry-note">Preview validates the mock rules before import is allowed.</div>
                        </div>

                        <div class="bulk-entry-form-grid bulk-entry-form-grid--four">
                            <label class="bulk-entry-field bulk-entry-field--span-2">
                                <span>Mock Title</span>
                                <input class="admin-input" type="text" name="mock_title" value="{{ old('mock_title') }}" placeholder="e.g. SSC CGL 2025 Tier 1 Shift 2">
                            </label>

                            <label class="bulk-entry-field">
                                <span>Time (minutes)</span>
                                <input class="admin-input" type="number" min="1" name="duration_minutes" value="{{ old('duration_minutes') }}" placeholder="e.g. 60">
                            </label>

                            <label class="bulk-entry-field">
                                <span>Marks Per Question</span>
                                <input class="admin-input" type="number" min="0.01" step="0.01" name="mark_per_question" value="{{ old('mark_per_question') }}" placeholder="e.g. 2">
                            </label>
                        </div>

                        <div class="bulk-entry-form-grid bulk-entry-form-grid--three">
                            <div class="bulk-entry-field">
                                <span>Negative Marking</span>
                                <label class="bulk-entry-checkline">
                                    <input
                                        id="negative-mark-enabled"
                                        name="negative_mark_enabled"
                                        value="1"
                                        type="checkbox"
                                        class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                                        @checked(old('negative_mark_enabled'))
                                    >
                                    <span>Deduct marks for wrong answers</span>
                                </label>
                            </div>

                            <label class="bulk-entry-field">
                                <span>Deduct Per Wrong</span>
                                <input
                                    id="negative-mark-input"
                                    class="admin-input"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    name="negative_mark"
                                    value="{{ old('negative_mark') }}"
                                    placeholder="e.g. 0.50"
                                >
                            </label>

                            <label class="bulk-entry-field">
                                <span>Deduct Per Unattempted</span>
                                <input class="admin-input" type="number" min="0" step="0.01" name="unselected_penalty" value="{{ old('unselected_penalty') }}" placeholder="e.g. 0">
                            </label>
                        </div>

                        <label class="bulk-entry-field">
                            <span>Comment</span>
                            <textarea class="admin-input bulk-entry-textarea bulk-entry-textarea--compact" name="comment" placeholder="Internal note or paper reference">{{ old('comment') }}</textarea>
                        </label>
                    </div>

                    <div class="bulk-entry-upload-grid">
                        <label class="bulk-entry-field">
                            <span>Upload CSV or JSON File</span>
                            <span class="bulk-entry-uploadbox">
                                <input class="admin-input bulk-entry-file-input" type="file" name="payload_file" accept=".csv,.json,.txt,application/json,text/csv">
                            </span>
                            <span class="bulk-entry-field__hint">CSV must use the exact headers shown on the left. If both file and JSON are provided, the file is used first.</span>
                        </label>

                        <label class="bulk-entry-field">
                            <span>JSON payload</span>
                            <textarea class="admin-input bulk-entry-textarea" name="json_payload" spellcheck="false">{{ old('json_payload', '') }}</textarea>
                            <span class="bulk-entry-field__hint">Paste a JSON array of question objects when you are not uploading a file. Keep <code>question_uid</code> stable when the source question already has a code; for normal question uploads it can stay blank, but for PYQ uploads you should fill it.</span>
                        </label>
                    </div>

                    <div class="bulk-entry-actions">
                        <button type="submit" class="primary-cta bulk-entry-primary">Generate Preview</button>
                        <a href="{{ route('admin.taxonomy.questions.index') }}" class="secondary-cta bulk-entry-secondary">Open Question List</a>
                    </div>
                </form>
            </section>
        </div>

        @if ($previewBatch)
            <section class="admin-card bulk-entry-section-card">
                <div class="bulk-entry-card__head">
                    <div class="bulk-entry-card__copy">
                        <p class="bulk-entry-card__title">Preview summary</p>
                        <p class="bulk-entry-card__subtitle">Review exact counts before import. Rows with errors or duplicates stay out of the final import.</p>
                    </div>

                    <div class="bulk-entry-actions">
                        <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.commit') }}">
                            @csrf
                            <button type="submit" class="primary-cta bulk-entry-primary" @disabled(!($previewBatch['can_commit'] ?? false))>
                                Import Valid Rows
                            </button>
                        </form>
                    </div>
                </div>

                <div class="bulk-entry-summary-grid">
                    @foreach ([
                        ['label' => 'Total', 'value' => data_get($previewBatch, 'summary.total', 0), 'tone' => 'default'],
                        ['label' => 'Correct / Ready', 'value' => data_get($previewBatch, 'summary.ready', 0), 'tone' => 'success'],
                        ['label' => 'Skipped / Duplicate', 'value' => data_get($previewBatch, 'summary.duplicates', 0), 'tone' => 'warning'],
                        ['label' => 'Errors', 'value' => data_get($previewBatch, 'summary.errors', 0), 'tone' => 'danger'],
                    ] as $stat)
                        <div class="bulk-entry-stat-card bulk-entry-stat-card--{{ $stat['tone'] }}">
                            <p class="bulk-entry-stat-card__label">{{ $stat['label'] }}</p>
                            <p class="bulk-entry-stat-card__value">{{ $stat['value'] }}</p>
                        </div>
                    @endforeach
                </div>

                @if (! empty($previewBatch['global_errors']))
                    <div class="bulk-entry-alert bulk-entry-alert--danger">
                        <p class="bulk-entry-alert__title">Import is blocked until these batch-level issues are fixed.</p>
                        <ul class="bulk-entry-alert__list">
                            @foreach ($previewBatch['global_errors'] as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="bulk-entry-preview-stack">
                    @foreach (($previewBatch['rows'] ?? []) as $rowIndex => $row)
                        @php
                            $form = $row['form'] ?? [];
                            $status = $row['status'] ?? 'error';
                            $statusClasses = match ($status) {
                                'ready' => 'bulk-entry-badge bulk-entry-badge--success',
                                'duplicate' => 'bulk-entry-badge bulk-entry-badge--warning',
                                default => 'bulk-entry-badge bulk-entry-badge--danger',
                            };
                        @endphp

                        <div class="bulk-entry-preview-card">
                            <div class="bulk-entry-card__head">
                                <div class="bulk-entry-card__copy">
                                    <div class="bulk-entry-badge-row">
                                        <span class="bulk-entry-badge bulk-entry-badge--soft">Question {{ $row['row_number'] }}</span>
                                        <span class="{{ $statusClasses }}">{{ ucfirst($status) }}</span>
                                        <span class="bulk-entry-badge bulk-entry-badge--soft">{{ $row['language_label'] ?? 'Language rule' }}</span>
                                    </div>
                                    <p class="bulk-entry-preview-card__title">{{ $row['display_question'] ?? 'Untitled question' }}</p>
                                    <p class="bulk-entry-preview-card__path">
                                        {{ data_get($row, 'taxonomy_path.exam', '-') }}
                                        /
                                        {{ data_get($row, 'taxonomy_path.subject', '-') }}
                                        /
                                        {{ data_get($row, 'taxonomy_path.master_topic', '-') }}
                                        /
                                        {{ data_get($row, 'taxonomy_path.category_topic', '-') }}
                                    </p>
                                </div>

                                <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.preview.destroy', $rowIndex) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="secondary-cta bulk-entry-secondary">Delete Row</button>
                                </form>
                            </div>

                            <div class="bulk-entry-badge-row">
                                @foreach ([
                                    'exam' => 'New exam',
                                    'subject' => 'New subject',
                                    'master_topic' => 'New master topic',
                                    'category_topic' => 'New category',
                                ] as $flag => $label)
                                    @if (data_get($row, "will_create.$flag"))
                                        <span class="bulk-entry-badge bulk-entry-badge--info">{{ $label }}</span>
                                    @endif
                                @endforeach

                                @if (filled($row['duplicate_reason'] ?? null))
                                    <span class="bulk-entry-badge bulk-entry-badge--warning">{{ $row['duplicate_reason'] }}</span>
                                @endif
                            </div>

                            @if (! empty($row['errors']))
                                <div class="bulk-entry-alert bulk-entry-alert--danger">
                                    <p class="bulk-entry-alert__title">Exact row errors</p>
                                    <ul class="bulk-entry-alert__list">
                                        @foreach ($row['errors'] as $message)
                                            <li>{{ $message }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <details class="bulk-entry-details">
                                <summary>Edit this preview row</summary>

                                <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.preview.update', $rowIndex) }}" class="bulk-entry-edit-form">
                                    @csrf
                                    @method('PUT')

                                    <div class="bulk-entry-form-grid bulk-entry-form-grid--four">
                                        <label class="bulk-entry-field">
                                            <span>Question UID</span>
                                            <input class="admin-input" type="text" name="question_uid" value="{{ $form['question_uid'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Exam</span>
                                            <input class="admin-input" type="text" name="exam" value="{{ $form['exam'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Subject</span>
                                            <input class="admin-input" type="text" name="subject" value="{{ $form['subject'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Master Topic</span>
                                            <input class="admin-input" type="text" name="master_topic" value="{{ $form['master_topic'] ?? '' }}">
                                        </label>
                                    </div>

                                    <div class="bulk-entry-form-grid bulk-entry-form-grid--four">
                                        <label class="bulk-entry-field">
                                            <span>Category Topic</span>
                                            <input class="admin-input" type="text" name="category_topic" value="{{ $form['category_topic'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Exam Slug</span>
                                            <input class="admin-input" type="text" name="exam_slug" value="{{ $form['exam_slug'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Subject Slug</span>
                                            <input class="admin-input" type="text" name="subject_slug" value="{{ $form['subject_slug'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Master Topic Slug</span>
                                            <input class="admin-input" type="text" name="master_topic_slug" value="{{ $form['master_topic_slug'] ?? '' }}">
                                        </label>
                                    </div>

                                    <div class="bulk-entry-form-grid bulk-entry-form-grid--two">
                                        <label class="bulk-entry-field">
                                            <span>Category Slug</span>
                                            <input class="admin-input" type="text" name="category_slug" value="{{ $form['category_slug'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Correct Option</span>
                                            <input class="admin-input" type="text" name="correct_option" value="{{ $form['correct_option'] ?? '' }}">
                                        </label>
                                    </div>

                                    <div class="bulk-entry-form-grid bulk-entry-form-grid--two">
                                        <label class="bulk-entry-field">
                                            <span>Question English</span>
                                            <textarea class="admin-input bulk-entry-textarea bulk-entry-textarea--compact" name="question_text_en">{{ $form['question_text_en'] ?? '' }}</textarea>
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Question Hindi</span>
                                            <textarea class="admin-input bulk-entry-textarea bulk-entry-textarea--compact" name="question_text_hi">{{ $form['question_text_hi'] ?? '' }}</textarea>
                                        </label>
                                    </div>

                                    <div class="bulk-entry-form-grid bulk-entry-form-grid--four">
                                        @foreach ([
                                            'option_a_en' => 'Option A (EN)',
                                            'option_b_en' => 'Option B (EN)',
                                            'option_c_en' => 'Option C (EN)',
                                            'option_d_en' => 'Option D (EN)',
                                            'option_a_hi' => 'Option A (HI)',
                                            'option_b_hi' => 'Option B (HI)',
                                            'option_c_hi' => 'Option C (HI)',
                                            'option_d_hi' => 'Option D (HI)',
                                        ] as $field => $label)
                                            <label class="bulk-entry-field">
                                                <span>{{ $label }}</span>
                                                <input class="admin-input" type="text" name="{{ $field }}" value="{{ $form[$field] ?? '' }}">
                                            </label>
                                        @endforeach
                                    </div>

                                    <div class="bulk-entry-form-grid bulk-entry-form-grid--two">
                                        <label class="bulk-entry-field">
                                            <span>Explanation English</span>
                                            <textarea class="admin-input bulk-entry-textarea bulk-entry-textarea--compact" name="explanation_en">{{ $form['explanation_en'] ?? '' }}</textarea>
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Explanation Hindi</span>
                                            <textarea class="admin-input bulk-entry-textarea bulk-entry-textarea--compact" name="explanation_hi">{{ $form['explanation_hi'] ?? '' }}</textarea>
                                        </label>
                                    </div>

                                    <div class="bulk-entry-form-grid bulk-entry-form-grid--four">
                                        <label class="bulk-entry-field">
                                            <span>Difficulty</span>
                                            <input class="admin-input" type="text" name="difficulty" value="{{ $form['difficulty'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Source</span>
                                            <input class="admin-input" type="text" name="source" value="{{ $form['source'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Tag</span>
                                            <input class="admin-input" type="text" name="tag" value="{{ $form['tag'] ?? '' }}">
                                        </label>
                                        <label class="bulk-entry-field">
                                            <span>Is Active</span>
                                            <select class="admin-input" name="is_active">
                                                <option value="true" @selected(($form['is_active'] ?? 'true') === 'true')>true</option>
                                                <option value="false" @selected(($form['is_active'] ?? 'true') === 'false')>false</option>
                                            </select>
                                        </label>
                                    </div>

                                    <div class="bulk-entry-actions">
                                        <button type="submit" class="primary-cta bulk-entry-primary">Update Preview Row</button>
                                    </div>
                                </form>
                            </details>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="admin-card bulk-entry-section-card">
            <div class="bulk-entry-card__head">
                <div class="bulk-entry-card__copy">
                    <p class="bulk-entry-card__title">Recent question entries</p>
                    <p class="bulk-entry-card__subtitle">Latest questions stored through the taxonomy question table.</p>
                </div>
                <a href="{{ route('admin.taxonomy.questions.index') }}" class="bulk-entry-card__link">Manage All Questions</a>
            </div>

            <div class="bulk-entry-recent-table">
                <table>
                    <thead>
                        <tr>
                            <th class="bulk-entry-recent-table__id">ID</th>
                            <th class="bulk-entry-recent-table__subject">Subject</th>
                            <th class="bulk-entry-recent-table__master">Master Topic</th>
                            <th class="bulk-entry-recent-table__category">Category</th>
                            <th class="bulk-entry-recent-table__question">Question</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentQuestions as $question)
                            <tr>
                                <td class="bulk-entry-recent-table__id">{{ $question->id }}</td>
                                <td>{{ $question->categoryTopic?->masterTopic?->subject?->name }}</td>
                                <td>{{ $question->categoryTopic?->masterTopic?->name }}</td>
                                <td>{{ $question->categoryTopic?->name }}</td>
                                <td title="{{ $question->question_text }}">
                                    <span class="bulk-entry-recent-question">{{ \Illuminate\Support\Str::limit($question->question_text, 110) }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="bulk-entry-recent-empty">No taxonomy questions imported yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="bulk-entry-recent-cards">
                @forelse ($recentQuestions as $question)
                    <article class="bulk-entry-recent-card">
                        <div class="bulk-entry-recent-card__item">
                            <span class="bulk-entry-recent-card__label">ID</span>
                            <span class="bulk-entry-recent-card__value">{{ $question->id }}</span>
                        </div>
                        <div class="bulk-entry-recent-card__item">
                            <span class="bulk-entry-recent-card__label">Subject</span>
                            <span class="bulk-entry-recent-card__value">{{ $question->categoryTopic?->masterTopic?->subject?->name }}</span>
                        </div>
                        <div class="bulk-entry-recent-card__item">
                            <span class="bulk-entry-recent-card__label">Master Topic</span>
                            <span class="bulk-entry-recent-card__value">{{ $question->categoryTopic?->masterTopic?->name }}</span>
                        </div>
                        <div class="bulk-entry-recent-card__item">
                            <span class="bulk-entry-recent-card__label">Category</span>
                            <span class="bulk-entry-recent-card__value">{{ $question->categoryTopic?->name }}</span>
                        </div>
                        <div class="bulk-entry-recent-card__item">
                            <span class="bulk-entry-recent-card__label">Question</span>
                            <span class="bulk-entry-recent-card__value">{{ $question->question_text }}</span>
                        </div>
                    </article>
                @empty
                    <div class="bulk-entry-recent-empty">No taxonomy questions imported yet.</div>
                @endforelse
            </div>
        </section>
    </div>

    <script>
        (() => {
            const panel = document.getElementById('pyq-config-panel');
            const radios = Array.from(document.querySelectorAll('input[name="import_mode"]'));
            const negativeCheckbox = document.getElementById('negative-mark-enabled');
            const negativeInput = document.getElementById('negative-mark-input');

            if (!panel || radios.length === 0) {
                return;
            }

            const syncPanel = () => {
                const mode = radios.find((input) => input.checked)?.value || 'questions_only';
                const enabled = mode === 'pyq_with_mock';

                panel.classList.toggle('hidden', !enabled);

                if (negativeInput) {
                    negativeInput.toggleAttribute('disabled', !enabled || !negativeCheckbox?.checked);
                }
            };

            radios.forEach((input) => input.addEventListener('change', syncPanel));
            negativeCheckbox?.addEventListener('change', syncPanel);
            syncPanel();
        })();
    </script>
</x-layouts.admin>
