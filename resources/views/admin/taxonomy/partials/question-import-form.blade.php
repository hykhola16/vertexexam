@php
    $showImportModeSwitcher = $showImportModeSwitcher ?? true;
    $importDefaults = $importDefaults ?? [];
    $selectedImportMode = old('import_mode', $showImportModeSwitcher ? 'questions_only' : 'pyq_existing_mock');
    $isPyqPanelVisible = ! $showImportModeSwitcher || $selectedImportMode === 'pyq_with_mock';
    $panelId = $panelId ?? 'pyq-config-panel';
    $negativeCheckboxId = $negativeCheckboxId ?? 'negative-mark-enabled';
    $negativeInputId = $negativeInputId ?? 'negative-mark-input';
    $formRouteParameters = $formRouteParameters ?? [];
    $downloadLinks = $downloadLinks ?? [];
@endphp

<section class="admin-card bulk-entry-card">
    <div class="bulk-entry-card__head">
        <div class="bulk-entry-card__copy">
            <p class="bulk-entry-card__title">{{ $title ?? 'Upload & Preview' }}</p>
            <p class="bulk-entry-card__subtitle">{{ $subtitle ?? 'The file is not imported immediately. First a row-by-row preview is generated, then you can edit, delete, and finally import only valid rows.' }}</p>
        </div>
        @if ($downloadLinks !== [])
            <div class="bulk-entry-actions bulk-entry-actions--compact">
                @foreach ($downloadLinks as $link)
                    <a href="{{ $link['href'] }}" class="secondary-cta bulk-entry-secondary">{{ $link['label'] }}</a>
                @endforeach
            </div>
        @endif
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

    <form method="POST" action="{{ route($formRouteName, $formRouteParameters) }}" enctype="multipart/form-data" class="bulk-entry-form">
        @csrf

        @if ($showImportModeSwitcher)
            <div class="bulk-entry-mode-grid">
                <label class="bulk-entry-mode-card">
                    <span class="bulk-entry-mode-card__radio">
                        <input
                            type="radio"
                            name="import_mode"
                            value="questions_only"
                            class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                            @checked($selectedImportMode === 'questions_only')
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
                            @checked($selectedImportMode === 'pyq_with_mock')
                        >
                        <span class="bulk-entry-mode-card__title">PYQ Import + Auto Mock</span>
                    </span>
                    <span class="bulk-entry-mode-card__copy">After successful import, a fixed-order PYQ mock is also created from the valid rows.</span>
                </label>
            </div>
        @endif

        <div id="{{ $panelId }}" class="bulk-entry-pyq-panel @if (! $isPyqPanelVisible) hidden @endif">
            <div class="bulk-entry-card__head">
                <div class="bulk-entry-card__copy">
                    <p class="bulk-entry-card__title">{{ $pyqTitle ?? 'PYQ Mock Configuration' }}</p>
                    <p class="bulk-entry-card__subtitle">{{ $pyqSubtitle ?? 'Every valid row needs a unique question_uid, and all valid rows must belong to one exam only.' }}</p>
                </div>
                <div class="bulk-entry-note">{{ $pyqNote ?? 'Preview validates the mock rules before import is allowed.' }}</div>
            </div>

            <div class="bulk-entry-form-grid bulk-entry-form-grid--four">
                <label class="bulk-entry-field bulk-entry-field--span-2">
                    <span>Mock Title</span>
                    <input class="admin-input" type="text" name="mock_title" value="{{ old('mock_title', $importDefaults['mock_title'] ?? '') }}" placeholder="e.g. SSC CGL 2025 Tier 1 Shift 2">
                </label>

                <label class="bulk-entry-field">
                    <span>Time (minutes)</span>
                    <input class="admin-input" type="number" min="1" name="duration_minutes" value="{{ old('duration_minutes', $importDefaults['duration_minutes'] ?? '') }}" placeholder="e.g. 60">
                </label>

                <label class="bulk-entry-field">
                    <span>Marks Per Question</span>
                    <input class="admin-input" type="number" min="0.01" step="0.01" name="mark_per_question" value="{{ old('mark_per_question', $importDefaults['mark_per_question'] ?? '') }}" placeholder="e.g. 2">
                </label>
            </div>

            <div class="bulk-entry-form-grid bulk-entry-form-grid--three">
                <div class="bulk-entry-field">
                    <span>Negative Marking</span>
                    <label class="bulk-entry-checkline">
                        <input
                            id="{{ $negativeCheckboxId }}"
                            name="negative_mark_enabled"
                            value="1"
                            type="checkbox"
                            class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                            @checked(old('negative_mark_enabled', $importDefaults['negative_mark_enabled'] ?? false))
                        >
                        <span>Deduct marks for wrong answers</span>
                    </label>
                </div>

                <label class="bulk-entry-field">
                    <span>Deduct Per Wrong</span>
                    <input
                        id="{{ $negativeInputId }}"
                        class="admin-input"
                        type="number"
                        min="0"
                        step="0.01"
                        name="negative_mark"
                        value="{{ old('negative_mark', $importDefaults['negative_mark'] ?? '') }}"
                        placeholder="e.g. 0.50"
                    >
                </label>

                <label class="bulk-entry-field">
                    <span>Deduct Per Unattempted</span>
                    <input class="admin-input" type="number" min="0" step="0.01" name="unselected_penalty" value="{{ old('unselected_penalty', $importDefaults['unselected_penalty'] ?? '') }}" placeholder="e.g. 0">
                </label>
            </div>

            <label class="bulk-entry-field">
                <span>Comment</span>
                <textarea class="admin-input bulk-entry-textarea bulk-entry-textarea--compact" name="comment" placeholder="Internal note or paper reference">{{ old('comment', $importDefaults['comment'] ?? '') }}</textarea>
            </label>
        </div>

        <div class="bulk-entry-upload-grid">
            <label class="bulk-entry-field">
                <span>Upload Excel, CSV, or JSON File</span>
                <span class="bulk-entry-uploadbox">
                    <input class="admin-input bulk-entry-file-input" type="file" name="payload_file" accept=".xlsx,.xls,.csv,.json,.txt,application/json,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                </span>
                <span class="bulk-entry-field__hint">Excel `.xlsx` is supported directly. `.xls` works for HTML-table export sheets. CSV must use the exact headers shown on the bulk import page. If both file and JSON are provided, the file is used first.</span>
            </label>

            <label class="bulk-entry-field">
                <span>JSON payload</span>
                <textarea class="admin-input bulk-entry-textarea" name="json_payload" spellcheck="false">{{ old('json_payload', '') }}</textarea>
                <span class="bulk-entry-field__hint">Paste a JSON array of question objects when you are not uploading a file. Keep <code>question_uid</code> stable when the source question already has a code; for normal question uploads it can stay blank, but for PYQ uploads you should fill it.</span>
            </label>
        </div>

        <div class="bulk-entry-actions">
            <button type="submit" class="primary-cta bulk-entry-primary">{{ $submitLabel ?? 'Generate Preview' }}</button>
            @if (! empty($secondaryRouteName ?? null))
                <a href="{{ route($secondaryRouteName, $secondaryRouteParameters ?? []) }}" class="secondary-cta bulk-entry-secondary">{{ $secondaryLabel ?? 'Open Question List' }}</a>
            @endif
        </div>
    </form>
</section>

<script>
    (() => {
        const panel = document.getElementById(@js($panelId));
        const radios = Array.from(document.querySelectorAll('input[name="import_mode"]'));
        const negativeCheckbox = document.getElementById(@js($negativeCheckboxId));
        const negativeInput = document.getElementById(@js($negativeInputId));
        const modeIsFixedPyq = {{ $showImportModeSwitcher ? 'false' : 'true' }};

        if (!panel) {
            return;
        }

        const syncPanel = () => {
            const mode = radios.find((input) => input.checked)?.value || (modeIsFixedPyq ? 'pyq_existing_mock' : 'questions_only');
            const enabled = modeIsFixedPyq || mode === 'pyq_with_mock';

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
