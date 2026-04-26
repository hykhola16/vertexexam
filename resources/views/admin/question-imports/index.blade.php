<x-layouts.admin title="Bulk Question Upload" eyebrow="Structured Import" heading="Bulk question upload" subheading="Upload JSON, CSV, or Excel payloads safely, preview mapping quality, and auto-create missing topic structures under the selected exam.">
    <div class="grid gap-6 xl:grid-cols-[0.9fr,0.8fr]">
        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-lg font-semibold text-white">Structured Import</p>
                    <p class="mt-2 max-w-xl text-sm text-slate-300">
                        JSON ya CSV payload ko preview karke safe import karo. Invalid rows process se pehle isolate ho jayengi, aur selected exam ke andar missing topic, sub topic, aur tags auto-create ho sakte hain.
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.question-imports.preview') }}" enctype="multipart/form-data" class="mt-6 space-y-4">
                @csrf

                <div>
                    <label class="mb-2 block text-xs uppercase tracking-[0.24em] text-slate-300">Source Name</label>
                    <input class="admin-input" name="source_name" value="{{ old('source_name') }}" placeholder="March batch">
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="mb-2 block text-xs uppercase tracking-[0.24em] text-slate-300">Select Exam</label>
                        <select class="admin-input" name="exam_id" onchange="window.location='{{ route('admin.question-imports.index') }}?exam_id='+this.value">
                            <option value="">Optional</option>
                            @foreach ($exams as $exam)
                                <option value="{{ $exam->id }}" @selected((string) old('exam_id', $selectedExam?->id) === (string) $exam->id)>{{ $exam->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-2 block text-xs uppercase tracking-[0.24em] text-slate-300">Select Subject</label>
                        <select class="admin-input" name="subject_id">
                            <option value="">Optional</option>
                            @foreach ($subjects as $subject)
                                <option value="{{ $subject->id }}" @selected((string) old('subject_id', $selectedSubject?->id) === (string) $subject->id)>{{ $subject->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <p class="text-sm text-slate-300">
                    Agar payload me exam ya subject missing ho, to selected defaults auto-apply ho jayenge. Exam select karne par subject list usi exam mapping ke hisaab se filter hoti hai.
                </p>

                <div>
                    <label class="mb-2 block text-xs uppercase tracking-[0.24em] text-slate-300">Upload File</label>
                    <input class="admin-input file:mr-4 file:rounded-xl file:border-0 file:bg-white/10 file:px-4 file:py-2 file:text-sm file:font-medium file:text-white" type="file" name="payload_file" accept=".json,.csv,.xlsx">
                    <p class="mt-2 text-xs text-slate-400">Supported: JSON, CSV, Excel (.xlsx)</p>
                </div>

                <div>
                    <label class="mb-2 block text-xs uppercase tracking-[0.24em] text-slate-300">JSON / CSV Payload</label>
                    <textarea class="admin-input admin-textarea-xl" name="payload_text" rows="14" placeholder="Paste JSON or CSV payload here">{{ old('payload_text') }}</textarea>
                </div>

                @if ($errors->has('payload_text') || $errors->has('payload_file'))
                    <div class="rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                        {{ $errors->first('payload_text') ?: $errors->first('payload_file') }}
                    </div>
                @endif

                <div class="grid gap-4 xl:grid-cols-[1fr,1fr]">
                    <div class="min-w-0 rounded-[22px] border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.24em] text-slate-300">JSON Example</p>
                        <pre class="mt-3 whitespace-pre-wrap break-words font-mono text-xs leading-6 text-slate-200">{{ $jsonExample }}</pre>
                    </div>
                    <div class="min-w-0 rounded-[22px] border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.24em] text-slate-300">CSV Header Example</p>
                        <p class="mt-3 break-all font-mono text-xs leading-6 text-slate-200">{{ $csvExample }}</p>
                    </div>
                </div>

                <button class="primary-cta">Preview Import</button>
            </form>
        </section>

        <section class="space-y-6">
            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Import quality summary</p>
                <p class="mt-2 text-sm text-slate-300">
                    Preview aur import history ko yahan quickly inspect karo. Payload submit karte hi ready vs duplicate rows aur auto-create actions yahin dikhenge.
                </p>

                @if ($previewBatch)
                    @php
                        $previewSummary = $previewBatch->notes['preview_summary'] ?? [];
                        $failureSamples = $previewBatch->notes['failure_samples'] ?? [];
                        $duplicateSamples = $previewBatch->notes['duplicate_samples'] ?? [];
                        $importSummary = $previewBatch->notes['import_summary'] ?? [];
                    @endphp

                    <div class="mt-5 rounded-[22px] border border-white/8 bg-white/5 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-white">{{ $previewBatch->source_name }}</p>
                                <p class="mt-1 text-xs uppercase tracking-[0.22em] text-slate-400">{{ strtoupper($previewBatch->format) }} • {{ $previewBatch->status }}</p>
                            </div>
                            @if ($previewBatch->status === 'previewed')
                                <form method="POST" action="{{ route('admin.question-imports.commit', $previewBatch) }}">
                                    @csrf
                                    <button class="primary-cta">Commit Import</button>
                                </form>
                            @endif
                        </div>

                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <div class="rounded-2xl border border-white/8 bg-slate-950/40 px-4 py-4">
                                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">Rows</p>
                                <div class="mt-3 space-y-2 text-sm text-slate-200">
                                    <p>Total {{ $previewBatch->total_rows }}</p>
                                    <p>Valid {{ $previewBatch->valid_rows }}</p>
                                    <p>Imported {{ $previewBatch->imported_rows }}</p>
                                    <p>Failed {{ $previewBatch->failed_rows }}</p>
                                    <p>Skipped {{ $previewBatch->duplicate_rows }}</p>
                                </div>
                            </div>
                            <div class="rounded-2xl border border-white/8 bg-slate-950/40 px-4 py-4">
                                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">Auto Create Actions</p>
                                <div class="mt-3 space-y-2 text-sm text-slate-200">
                                    <p>Topics {{ $previewSummary['new_topics'] ?? 0 }}</p>
                                    <p>Sub Topics {{ $previewSummary['new_subtopics'] ?? 0 }}</p>
                                    <p>Tags {{ $previewSummary['new_tags'] ?? 0 }}</p>
                                    <p>Skip Duplicates {{ $previewSummary['skipped_duplicates'] ?? 0 }}</p>
                                    <p>Format {{ $previewSummary['format_label'] ?? strtoupper($previewBatch->format) }}</p>
                                </div>
                            </div>
                        </div>

                        @if (! empty($previewBatch->payload_preview))
                            <div class="mt-5 rounded-[22px] border border-white/8 bg-slate-950/30 px-4 py-4">
                                <p class="text-sm font-semibold text-white">Preview rows</p>
                                <div class="mt-3 space-y-3">
                                    @foreach ($previewBatch->payload_preview as $row)
                                        @php
                                            $rowStatus = $row['status'] ?? ($row['valid'] ? 'ready' : 'invalid');
                                            $badgeClass = match ($rowStatus) {
                                                'skipped' => 'bg-amber-500/15 text-amber-100',
                                                'ready' => 'bg-emerald-500/15 text-emerald-100',
                                                default => 'bg-rose-500/15 text-rose-100',
                                            };
                                            $messageClass = $rowStatus === 'skipped' ? 'text-amber-100' : 'text-rose-100';
                                        @endphp
                                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <p class="text-sm font-medium text-white">Row {{ $row['row'] }}</p>
                                                    <p class="mt-1 text-sm text-slate-300">{{ $row['question'] }}</p>
                                                    <p class="mt-2 text-xs text-slate-400">{{ $row['exam'] }} • {{ $row['subject'] }} @if(!empty($row['topic'])) • {{ $row['topic'] }} @endif @if(!empty($row['subtopic'])) • {{ $row['subtopic'] }} @endif</p>
                                                </div>
                                                <span class="rounded-full px-3 py-1 text-xs {{ $badgeClass }}">
                                                    {{ ucfirst($rowStatus) }}
                                                </span>
                                            </div>
                                            @if (! empty($row['errors']))
                                                <p class="mt-2 text-xs {{ $messageClass }}">{{ implode(' • ', $row['errors']) }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if (! empty($duplicateSamples))
                            <div class="mt-5 rounded-[22px] border border-amber-400/20 bg-amber-500/10 px-4 py-4">
                                <p class="text-sm font-semibold text-amber-100">Skipped duplicate samples</p>
                                <div class="mt-3 space-y-2 text-sm text-amber-50">
                                    @foreach ($duplicateSamples as $duplicate)
                                        <p>Row {{ $duplicate['row'] }}: {{ $duplicate['question'] }}</p>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if (! empty($failureSamples))
                            <div class="mt-5 rounded-[22px] border border-rose-400/20 bg-rose-500/10 px-4 py-4">
                                <p class="text-sm font-semibold text-rose-100">Invalid row samples</p>
                                <div class="mt-3 space-y-2 text-sm text-rose-50">
                                    @foreach ($failureSamples as $failure)
                                        <p>Row {{ $failure['row'] }}: {{ implode(' • ', $failure['errors']) }}</p>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if (! empty($importSummary))
                            <div class="mt-5 rounded-[22px] border border-white/8 bg-white/5 px-4 py-4">
                                <p class="text-sm font-semibold text-white">Import result</p>
                                <p class="mt-2 text-sm text-slate-300">Imported {{ $importSummary['imported_rows'] ?? 0 }} rows. Runtime failures {{ $importSummary['runtime_failed_rows'] ?? 0 }}.</p>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="mt-5 rounded-[22px] border border-dashed border-white/10 bg-white/5 px-5 py-8">
                        <p class="text-sm font-semibold text-white">No import preview yet.</p>
                        <p class="mt-2 text-sm text-slate-300">Payload submit karte hi ready vs duplicate rows yahin dikhengi.</p>
                    </div>
                @endif
            </div>

            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Recent imports</p>
                <p class="mt-2 text-sm text-slate-300">Sirf latest 5 batches ka quick review yahin dikhega.</p>

                <div class="mt-5 space-y-3">
                    @forelse ($recentImports as $import)
                        <a href="{{ route('admin.question-imports.index', ['batch' => $import->id, 'exam_id' => $import->exam_id]) }}" class="block rounded-[22px] border border-white/8 bg-white/5 px-4 py-4 transition hover:bg-white/10">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-white">{{ $import->source_name }}</p>
                                    <p class="mt-1 text-xs text-slate-400">
                                        Rows {{ $import->total_rows }} | Imported {{ $import->imported_rows }} | Failed {{ $import->failed_rows }} | Skipped {{ $import->duplicate_rows }}
                                    </p>
                                </div>
                                <span class="text-xs uppercase tracking-[0.22em] text-slate-400">{{ str_replace('_', ' ', $import->status) }}</span>
                            </div>
                            <p class="mt-3 text-xs text-slate-400">
                                {{ strtoupper($import->format) }} @if($import->exam) • {{ $import->exam->name }} @endif @if($import->subject) • {{ $import->subject->name }} @endif
                            </p>
                        </a>
                    @empty
                        <div class="rounded-[22px] border border-dashed border-white/10 bg-white/5 px-5 py-8">
                            <p class="text-sm font-semibold text-white">No imports yet.</p>
                            <p class="mt-2 text-sm text-slate-300">First preview batch create karte hi history yahin build hogi.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
</x-layouts.admin>
