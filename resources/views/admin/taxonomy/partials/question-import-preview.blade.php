@if ($previewBatch)
    @php
        $previewRouteParameters = $previewRouteParameters ?? [];
    @endphp

    <section class="admin-card bulk-entry-section-card">
        <div class="bulk-entry-card__head">
            <div class="bulk-entry-card__copy">
                <p class="bulk-entry-card__title">{{ $previewTitle ?? 'Preview summary' }}</p>
                <p class="bulk-entry-card__subtitle">{{ $previewSubtitle ?? 'Review exact counts before import. Rows with errors stay out; rows with matching question UID update the existing question.' }}</p>
            </div>

            <div class="bulk-entry-actions">
                <form method="POST" action="{{ route($commitRouteName, $previewRouteParameters) }}">
                    @csrf
                    <button type="submit" class="primary-cta bulk-entry-primary" @disabled(!($previewBatch['can_commit'] ?? false))>
                        {{ $commitButtonLabel ?? 'Import Valid Rows' }}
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
            @php
                $allPreviewRows = $previewBatch['rows'] ?? [];
                $displayPreviewRows = array_slice($allPreviewRows, 0, 100, true);
            @endphp

            @if (count($allPreviewRows) > 100)
                <div class="admin-alert admin-alert--warning">
                    Showing the first 100 of {{ number_format(count($allPreviewRows)) }} preview rows.
                    The remaining rows are still included in the import batch.
                </div>
            @endif

            @foreach ($displayPreviewRows as $rowIndex => $row)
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

                        <form method="POST" action="{{ route($destroyPreviewRouteName, array_merge($previewRouteParameters, ['rowIndex' => $rowIndex])) }}">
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

                        <form method="POST" action="{{ route($updatePreviewRouteName, array_merge($previewRouteParameters, ['rowIndex' => $rowIndex])) }}" class="bulk-entry-edit-form">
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
                                    'option_e_en' => 'Option E (EN)',
                                    'option_a_hi' => 'Option A (HI)',
                                    'option_b_hi' => 'Option B (HI)',
                                    'option_c_hi' => 'Option C (HI)',
                                    'option_d_hi' => 'Option D (HI)',
                                    'option_e_hi' => 'Option E (HI)',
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
