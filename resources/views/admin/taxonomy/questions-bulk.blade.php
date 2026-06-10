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

            @include('admin.taxonomy.partials.question-import-form', [
                'formRouteName' => 'admin.taxonomy.questions.bulk.store',
                'title' => 'Upload & Preview',
                'subtitle' => 'The file is not imported immediately. First a row-by-row preview is generated, then you can edit, delete, and finally import only valid rows.',
                'downloadLinks' => [
                    ['label' => 'Bulk Sample Excel', 'href' => route('admin.taxonomy.questions.bulk.sample-excel', ['mode' => 'bulk'])],
                    ['label' => 'PYQ Sample Excel', 'href' => route('admin.taxonomy.questions.bulk.sample-excel', ['mode' => 'pyq'])],
                ],
                'secondaryRouteName' => 'admin.taxonomy.questions.index',
                'secondaryLabel' => 'Open Question List',
                'panelId' => 'pyq-config-panel',
                'negativeCheckboxId' => 'negative-mark-enabled',
                'negativeInputId' => 'negative-mark-input',
            ])
        </div>

        @include('admin.taxonomy.partials.question-import-preview', [
            'previewBatch' => $previewBatch,
            'commitRouteName' => 'admin.taxonomy.questions.bulk.commit',
            'updatePreviewRouteName' => 'admin.taxonomy.questions.bulk.preview.update',
            'destroyPreviewRouteName' => 'admin.taxonomy.questions.bulk.preview.destroy',
        ])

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

</x-layouts.admin>
