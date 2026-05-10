@php
    $hydrationState = old('builder_state')
        ? [
            'taxonomy_exam_id' => old('taxonomy_exam_id'),
            'name' => old('name'),
            'mock_type' => old('mock_type'),
            'total_questions' => old('total_questions'),
            'duration_minutes' => old('duration_minutes'),
            'mark_per_question' => old('mark_per_question'),
            'negative_mark_enabled' => old('negative_mark_enabled'),
            'negative_mark' => old('negative_mark'),
            'unselected_penalty' => old('unselected_penalty'),
            'order_mode' => old('order_mode', 'random'),
            'comment' => old('comment'),
            'builder_state' => json_decode(old('builder_state'), true),
        ]
        : $initialMockState;
@endphp

<x-layouts.admin
    title="{{ $editingMock ? 'Edit Taxonomy Mock' : 'Taxonomy Mock Builder' }}"
    eyebrow="Assessment System"
    heading="{{ $editingMock ? 'Edit Mock' : 'Mock Builder' }}"
    subheading="Build and update the live taxonomy mock workflow using the current taxonomy question bank."
>
    @if ($errors->any())
        <div class="mb-6 rounded-2xl border border-red-400/25 bg-red-500/10 px-4 py-3 text-sm text-red-100">
            <p class="font-semibold">Builder save blocked due to validation errors:</p>
            <ul class="mt-2 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form
        method="POST"
        action="{{ $editingMock ? route('admin.taxonomy.mocks.update', $editingMock) : route('admin.taxonomy.mocks.store') }}"
        id="taxonomy-mock-form"
        class="grid gap-6 xl:grid-cols-[1.3fr,0.7fr]"
    >
        @csrf
        @if ($editingMock)
            @method('PUT')
        @endif

        <input type="hidden" name="builder_state" id="builder-state-input" value="{{ old('builder_state') }}">

        <section class="space-y-6">
            <div class="admin-card border border-amber-400/25 bg-amber-500/10">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-[0.2em] text-amber-200">Live Taxonomy Flow</p>
                        <p class="mt-2 text-sm text-amber-50">Yeh builder live taxonomy mocks ke liye hai. Student attempts aur current delivery engine isi workflow ke saath aligned rehte hain.</p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ route('admin.taxonomy.mocks.registry') }}" class="secondary-cta">Open Mock List</a>
                        @if ($editingMock)
                            <a href="{{ route('admin.taxonomy.mocks.show', $editingMock) }}" class="secondary-cta">Preview Saved Mock</a>
                        @endif
                    </div>
                </div>
            </div>

            <section class="admin-card">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold text-white">Step 1: Core Details</p>
                        <p class="mt-1 text-sm text-slate-300">Exam, type, name, total questions, total time, marking rules, and optional creator comment set karo.</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-sm text-slate-300">
                        Created on: <span class="text-white">{{ $creationTimestamp }}</span>
                    </div>
                </div>

                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-6">
                    <label class="block text-sm text-slate-200">
                        <span>Exam</span>
                        <select id="mock-exam" name="taxonomy_exam_id" class="admin-input mt-2 w-full">
                            <option value="">Select exam</option>
                            @foreach ($exams as $exam)
                                <option value="{{ $exam->id }}">{{ $exam->name }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="block text-sm text-slate-200">
                        <span>Mock Type</span>
                        <select id="mock-type" name="mock_type" class="admin-input mt-2 w-full">
                            <option value="">Select type</option>
                            @foreach ($mockTypes as $mockType)
                                <option value="{{ $mockType['value'] }}">{{ $mockType['label'] }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="block text-sm text-slate-200">
                        <span>Unique Mock Name</span>
                        <input id="mock-name" name="name" class="admin-input mt-2 w-full" type="text" placeholder="e.g. HSSC GD Reasoning Booster 01">
                    </label>

                    <label class="block text-sm text-slate-200">
                        <span>Total Questions</span>
                        <input id="mock-total-questions" name="total_questions" class="admin-input mt-2 w-full" type="number" min="1" placeholder="e.g. 100">
                    </label>

                    <label class="block text-sm text-slate-200">
                        <span>Total Time (minutes)</span>
                        <input id="mock-duration" name="duration_minutes" class="admin-input mt-2 w-full" type="number" min="1" placeholder="e.g. 90">
                    </label>

                    <label class="block text-sm text-slate-200">
                        <span>Options Per Question</span>
                        <input class="admin-input mt-2 w-full cursor-not-allowed opacity-80" type="text" value="5 (Option E = Not Attempted)" readonly>
                    </label>
                </div>

                <div class="mt-4 grid gap-4 lg:grid-cols-4">
                    <label class="block text-sm text-slate-200">
                        <span>Marks Per Question</span>
                        <input id="mock-mark-per-question" name="mark_per_question" class="admin-input mt-2 w-full" type="number" min="0.01" step="0.01" placeholder="e.g. 1">
                    </label>

                    <div class="block text-sm text-slate-200">
                        <span>Negative Marking</span>
                        <label class="mt-2 flex min-h-[44px] items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <input id="negative-mark-enabled" name="negative_mark_enabled" value="1" type="checkbox" class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400">
                            <span class="text-sm text-slate-200">Deduct marks for wrong answers</span>
                        </label>
                    </div>

                    <label class="block text-sm text-slate-200">
                        <span>Deduct Per Wrong Question</span>
                        <input id="negative-mark-input" name="negative_mark" class="admin-input mt-2 w-full" type="number" min="0" step="0.01" placeholder="e.g. 0.25">
                    </label>

                    <label class="block text-sm text-slate-200">
                        <span>Deduct Per Blank Question</span>
                        <input id="unselected-penalty-input" name="unselected_penalty" class="admin-input mt-2 w-full" type="number" min="0" step="0.01" placeholder="e.g. 1">
                    </label>
                </div>

                <div class="mt-4 grid gap-4 lg:grid-cols-[1fr,1fr]">
                    <label class="block text-sm text-slate-200">
                        <span>Optional Comment</span>
                        <textarea id="mock-comment" name="comment" class="admin-input mt-2 min-h-[116px] w-full" placeholder="Internal note, review instruction, ya creator comment."></textarea>
                    </label>

                    <div class="space-y-4">
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Type Guidance</p>
                            <p id="mock-type-copy" class="mt-2 text-sm text-slate-200">Mock type select karte hi yahan builder guidance dikh jayegi.</p>
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Reminder</p>
                            <p class="mt-2 text-sm text-slate-200">Final save par actual questions live taxonomy bank se pull honge. Subject totals ko exact mock total tak pahunchna zaroori hai.</p>
                        </div>
                        <div id="scoring-rule-box" class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Scoring Rule</p>
                            <p class="mt-2 text-sm text-slate-200">Marks per question aur negative marking rule yahan explain hoga.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="admin-card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-white">Step 2: Publish Order Rule</p>
                        <p class="mt-1 text-sm text-slate-300">Random shuffle ya subject-wise order choose karo. Master-topic level randomization hardcoded hi rahegi.</p>
                    </div>
                    <div id="publish-rule-box" class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-sm text-slate-300">
                        Order mode select karte hi final publish behavior yahan explain hoga.
                    </div>
                </div>

                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    @foreach ($orderModes as $orderMode)
                        <label class="rounded-2xl border border-white/10 bg-white/5 p-4 text-sm text-slate-200">
                            <span class="flex items-center gap-3">
                                <input type="radio" name="order_mode" value="{{ $orderMode['value'] }}" class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400">
                                <span class="font-semibold text-white">{{ $orderMode['label'] }}</span>
                            </span>
                            <span class="mt-2 block text-sm text-slate-300">{{ $orderMode['copy'] }}</span>
                        </label>
                    @endforeach
                </div>
            </section>

            <section class="admin-card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-white">Step 3: Subject Builder</p>
                        <p class="mt-1 text-sm text-slate-300">Har subject card me pehle total set karo. Easy/medium/hard numbers optional hain. Chahe to do, warna open difficulty pool se pull hoga. Uske baad optional master/category overrides set kar sakte ho.</p>
                    </div>
                    <button id="add-subject-lane" type="button" class="secondary-cta" disabled>Add Subject Card</button>
                </div>

                <div id="builder-allocation-status" class="mt-4 rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-sm text-slate-300">
                    Total mock questions ke against subject allocation status yahan live update hoga.
                </div>

                <div id="builder-empty-state" class="mt-5 rounded-2xl border border-dashed border-white/15 px-5 py-8 text-center text-sm text-slate-300">
                    Pehle exam aur mock type set karo, phir subject cards add karke live taxonomy mock build start karo.
                </div>

                <div id="subject-lanes" class="mt-5 space-y-5"></div>
            </section>

            <section class="admin-card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-white">Step 4: Final Preview</p>
                        <p class="mt-1 text-sm text-slate-300">Final submit se pehle summary verify karo. Save ke baad real pulled questions preview page par dikh jayenge.</p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button id="open-preview" type="button" class="secondary-cta">Refresh Final Preview</button>
                        <button type="submit" class="primary-cta">{{ $editingMock ? 'Update Mock' : 'Create Mock' }}</button>
                    </div>
                </div>

                <div id="final-preview-panel" class="mt-5 rounded-[26px] border border-white/10 bg-slate-950/45 p-5">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Core Preview</p>
                            <div data-preview-core class="mt-2 space-y-1 text-sm text-slate-200"></div>
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Order Rule</p>
                            <div data-preview-order class="mt-2 space-y-1 text-sm text-slate-200"></div>
                        </div>
                    </div>

                    <div class="mt-4 rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Lane Preview</p>
                        <div data-preview-lanes class="mt-3 space-y-3 text-sm text-slate-200"></div>
                    </div>
                </div>
            </section>
        </section>

        <aside class="space-y-6">
            <section class="admin-card">
                <p class="text-sm font-semibold text-white">Live Builder Summary</p>
                <div class="mt-4 space-y-3 text-sm text-slate-200">
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Mock Name</p>
                        <p data-summary-name class="mt-2 text-white">Not set</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Exam / Type</p>
                        <p data-summary-context class="mt-2 text-white">Exam aur mock type abhi pending hain.</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Question / Time / Order</p>
                        <p data-summary-meta class="mt-2 text-white">Total question, total time, aur order mode yahan reflect honge.</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Comment</p>
                        <p data-summary-comment class="mt-2 text-slate-300">No comment added.</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Subject Cards</p>
                        <div data-summary-lanes class="mt-2 space-y-2 text-slate-300">
                            <p>No subject cards yet.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="admin-card">
                <p class="text-sm font-semibold text-white">Rules Snapshot</p>
                <ul class="mt-4 space-y-3 text-sm text-slate-300">
                    <li>1. Full mock me multiple subjects allowed hain.</li>
                    <li>2. Subject mock aur topic mock me sirf one subject allowed hai.</li>
                    <li>3. Topic mock me exactly one master topic choose karna hoga.</li>
                    <li>4. Easy / Medium / Hard yahan number of questions hain, ratio nahi, aur ye optional hain.</li>
                    <li>5. Subject totals ka sum final save se pehle exact mock total ke equal hona chahiye.</li>
                    <li>6. Selected master topics optional hain; remaining subject count unselected master pools se random aayega.</li>
                    <li>7. Selected categories optional hain; remaining master count unselected category pools se random aayega.</li>
                    <li>8. Mathematics subject me category level hidden rahega.</li>
                    <li>9. Har mock question me fixed 5 options rahenge. Option E always Not Attempted rahega.</li>
                </ul>
            </section>
        </aside>
    </form>

    <template id="subject-lane-template">
        <section class="rounded-[26px] border border-white/10 bg-white/5 p-5" data-subject-lane>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-white" data-subject-title>Subject Card</p>
                    <p class="mt-1 text-sm text-slate-300">Step A: subject total set karo. Difficulty numbers optional hain. Step B: chahe to master overrides do.</p>
                </div>
                <button type="button" class="secondary-cta" data-remove-subject>Remove Subject</button>
            </div>

            <div class="mt-4 grid gap-4 lg:grid-cols-[1.1fr,0.7fr]">
                <label class="block text-sm text-slate-200">
                    <span>Choose Subject</span>
                    <select class="admin-input mt-2 w-full" data-subject-select>
                        <option value="">Select subject</option>
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Subject Question Count</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" placeholder="e.g. 25" data-subject-question-count>
                </label>
            </div>

            <div class="mt-4 grid gap-4 lg:grid-cols-3">
                <label class="block text-sm text-slate-200">
                    <span>Easy Questions (Optional)</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" placeholder="e.g. 8" data-difficulty="easy">
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Medium Questions (Optional)</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" placeholder="e.g. 10" data-difficulty="medium">
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Hard Questions (Optional)</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" placeholder="e.g. 7" data-difficulty="hard">
                </label>
            </div>

            <div class="mt-4 rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-sm text-slate-300" data-subject-bank-box>
                Subject select karte hi yahan available question bank counts dikh jayenge.
            </div>

            <div class="mt-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300" data-difficulty-box>
                Subject total set karne ke baad optional easy / medium / hard split summary yahan dikh jayegi.
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                <div class="text-sm text-slate-300">Optional Master Topic Overrides</div>
                <button type="button" class="primary-cta" data-add-master disabled>Add Master Topic Override</button>
            </div>

            <div class="mt-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300" data-subject-allocation-box>
                Master topic override summary yahan dikh jayegi.
            </div>

            <div class="mt-4 space-y-4" data-master-container></div>
        </section>
    </template>

    <template id="master-topic-template">
        <div class="rounded-2xl border border-white/10 bg-slate-950/45 p-4" data-master-card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-white">Master Topic Override</p>
                    <p class="mt-1 text-xs uppercase tracking-[0.18em] text-slate-400">Optional override layer</p>
                </div>
                <button type="button" class="secondary-cta" data-remove-master>Remove Master</button>
            </div>

            <div class="mt-4 grid gap-4 lg:grid-cols-[1.2fr,0.7fr,auto]">
                <label class="block text-sm text-slate-200">
                    <span>Choose Master Topic</span>
                    <select class="admin-input mt-2 w-full" data-master-select>
                        <option value="">Select master topic</option>
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Questions in this Master Topic</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" placeholder="e.g. 10" data-master-question-count>
                </label>

                <div class="flex items-end">
                    <button type="button" class="primary-cta" data-add-category disabled>Add Category Override</button>
                </div>
            </div>

            <div class="mt-4 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300" data-master-copy>
                Master topic select karne ke baad yahan question bank details dikhengi.
            </div>

            <div class="mt-3 rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-sm text-slate-300" data-master-allocation-box>
                Category override summary yahan dikh jayegi.
            </div>

            <div class="mt-4 space-y-3" data-category-container></div>
        </div>
    </template>

    <template id="category-topic-template">
        <div class="rounded-2xl border border-dashed border-white/15 bg-white/[0.03] p-4" data-category-row>
            <div class="grid gap-4 lg:grid-cols-[1.2fr,0.7fr,auto]">
                <label class="block text-sm text-slate-200">
                    <span>Choose Category Topic</span>
                    <select class="admin-input mt-2 w-full" data-category-select>
                        <option value="">Select category topic</option>
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Questions in this Category</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" placeholder="e.g. 4" data-category-question-count>
                </label>

                <div class="flex items-end">
                    <button type="button" class="secondary-cta" data-remove-category>Remove Category</button>
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-400" data-category-help>Select category and its exact allocated questions.</p>
        </div>
    </template>

    <script>
        const builderTree = @json($builderTree);
        const mockTypes = @json($mockTypes);
        const orderModes = @json($orderModes);
        const initialMockState = @json($hydrationState);

        const form = document.getElementById('taxonomy-mock-form');
        const builderStateInput = document.getElementById('builder-state-input');
        const examSelect = document.getElementById('mock-exam');
        const mockTypeSelect = document.getElementById('mock-type');
        const mockNameInput = document.getElementById('mock-name');
        const mockTotalQuestionsInput = document.getElementById('mock-total-questions');
        const mockDurationInput = document.getElementById('mock-duration');
        const mockMarkPerQuestionInput = document.getElementById('mock-mark-per-question');
        const negativeMarkEnabledInput = document.getElementById('negative-mark-enabled');
        const negativeMarkInput = document.getElementById('negative-mark-input');
        const unselectedPenaltyInput = document.getElementById('unselected-penalty-input');
        const mockCommentInput = document.getElementById('mock-comment');
        const addSubjectLaneButton = document.getElementById('add-subject-lane');
        const subjectLanes = document.getElementById('subject-lanes');
        const builderEmptyState = document.getElementById('builder-empty-state');
        const builderAllocationStatus = document.getElementById('builder-allocation-status');
        const typeCopy = document.getElementById('mock-type-copy');
        const publishRuleBox = document.getElementById('publish-rule-box');
        const scoringRuleBox = document.getElementById('scoring-rule-box');

        const toInt = (value) => {
            const parsed = Number.parseInt(value, 10);
            return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
        };

        const currentExam = () => builderTree.find((exam) => String(exam.id) === examSelect.value) || null;
        const currentMockType = () => mockTypeSelect.value;
        const currentMockTotal = () => toInt(mockTotalQuestionsInput.value);
        const currentOrderMode = () => document.querySelector('input[name="order_mode"]:checked')?.value || 'random';
        const currentMarkPerQuestion = () => {
            const parsed = Number.parseFloat(mockMarkPerQuestionInput.value || '0');
            return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
        };
        const currentNegativeMark = () => {
            const parsed = Number.parseFloat(negativeMarkInput.value || '0');
            return Number.isFinite(parsed) && parsed >= 0 ? parsed : 0;
        };
        const currentUnselectedPenalty = () => {
            const parsed = Number.parseFloat(unselectedPenaltyInput.value || '0');
            return Number.isFinite(parsed) && parsed >= 0 ? parsed : 0;
        };
        const getSubjectLanes = () => [...subjectLanes.querySelectorAll('[data-subject-lane]')];
        const getMasterCards = (lane) => [...lane.querySelectorAll('[data-master-card]')];
        const getCategoryRows = (masterCard) => [...masterCard.querySelectorAll('[data-category-row]')];
        const subjectQuestionCount = (lane) => toInt(lane.querySelector('[data-subject-question-count]')?.value);
        const masterQuestionCount = (masterCard) => toInt(masterCard.querySelector('[data-master-question-count]')?.value);
        const categoryQuestionCount = (row) => toInt(row.querySelector('[data-category-question-count]')?.value);
        const difficultyCount = (lane, key) => toInt(lane.querySelector(`[data-difficulty="${key}"]`)?.value);

        const setMessageState = (element, type, message) => {
            element.textContent = message;
            element.classList.remove('border-red-400/40', 'bg-red-500/10', 'text-red-100', 'border-emerald-400/30', 'bg-emerald-500/10', 'text-emerald-100');

            if (type === 'error') {
                element.classList.add('border-red-400/40', 'bg-red-500/10', 'text-red-100');
            } else if (type === 'success') {
                element.classList.add('border-emerald-400/30', 'bg-emerald-500/10', 'text-emerald-100');
            }
        };

        const clampInputValue = (input, max) => {
            if (!input) {
                return;
            }

            if (max <= 0) {
                input.value = '';
                return;
            }

            const currentValue = toInt(input.value);
            if (currentValue > max) {
                input.value = String(max);
            }
        };

        const typeRule = () => {
            if (currentMockType() === 'full') {
                return { maxSubjects: Infinity, maxMastersPerSubject: Infinity, addLabel: 'Add Subject Card' };
            }

            if (currentMockType() === 'subject') {
                return { maxSubjects: 1, maxMastersPerSubject: Infinity, addLabel: 'Add Subject Card (Max 1)' };
            }

            if (currentMockType() === 'topic') {
                return { maxSubjects: 1, maxMastersPerSubject: 1, addLabel: 'Add Subject Card (Max 1)' };
            }

            return { maxSubjects: 0, maxMastersPerSubject: 0, addLabel: 'Add Subject Card' };
        };

        const updateTypeCopy = () => {
            const type = mockTypes.find((item) => item.value === currentMockType());
            typeCopy.textContent = type ? type.copy : 'Mock type select karte hi yahan builder guidance dikh jayegi.';
        };

        const updatePublishRuleCopy = () => {
            if (currentOrderMode() === 'subject_ordered') {
                setMessageState(publishRuleBox, 'success', 'Subject-wise Order active hai. Subject card order maintain hoga, lekin har subject ke andar master-topic level randomization hardcoded rahegi.');
                return;
            }

            setMessageState(publishRuleBox, 'success', 'Random Shuffle active hai. Final pull par saare selected questions globally random order me distribute honge.');
        };

        const syncScoringControls = () => {
            mockMarkPerQuestionInput.readOnly = false;
            negativeMarkEnabledInput.disabled = false;
            negativeMarkInput.disabled = !negativeMarkEnabledInput.checked;
            setMessageState(
                scoringRuleBox,
                'success',
                negativeMarkEnabledInput.checked
                    ? `Each correct answer par ${currentMarkPerQuestion() || 0} marks milenge, har wrong answer par ${currentNegativeMark() || 0} marks deduct honge, Option E par 0 marks rahenge, aur blank question par ${currentUnselectedPenalty() || 0} marks deduct honge.`
                    : `Each correct answer par ${currentMarkPerQuestion() || 0} marks milenge. Wrong answer par koi negative marking nahi hai, Option E par 0 marks rahenge, aur blank question par ${currentUnselectedPenalty() || 0} marks deduct honge.`
            );
        };

        const syncBuilderAccess = () => {
            const rule = typeRule();
            const currentLanes = getSubjectLanes().length;

            addSubjectLaneButton.textContent = rule.addLabel;
            addSubjectLaneButton.disabled = !currentExam() || !currentMockType() || (rule.maxSubjects !== Infinity && currentLanes >= rule.maxSubjects);

            if (!examSelect.value) {
                builderEmptyState.textContent = 'Pehle exam select karo, phir mock type choose karke subject cards add karo.';
            } else if (!currentMockType()) {
                builderEmptyState.textContent = 'Mock type select karo, phir subject cards add karke builder continue karo.';
            } else if (currentMockType() === 'topic') {
                builderEmptyState.textContent = 'Topic mock me ek hi subject card aur uske andar exactly ek master topic override save hoga.';
            } else if (currentMockType() === 'subject') {
                builderEmptyState.textContent = 'Subject mock me ek hi subject card allowed hai.';
            } else {
                builderEmptyState.textContent = 'Full mock me multiple subject cards allowed hain.';
            }
        };

        const renderSubjectOptions = () => {
            const exam = currentExam();

            getSubjectLanes().forEach((lane) => {
                const select = lane.querySelector('[data-subject-select]');
                const selectedValue = select.value;
                const siblingValues = getSubjectLanes()
                    .filter((currentLane) => currentLane !== lane)
                    .map((currentLane) => currentLane.querySelector('[data-subject-select]')?.value)
                    .filter(Boolean);

                select.innerHTML = '<option value="">Select subject</option>';

                (exam?.subjects || []).forEach((subject) => {
                    if (siblingValues.includes(String(subject.id)) && String(subject.id) !== selectedValue) {
                        return;
                    }

                    const option = document.createElement('option');
                    option.value = subject.id;
                    option.textContent = `${subject.name} (${subject.question_count} bank)`;
                    option.selected = String(subject.id) === selectedValue;
                    select.appendChild(option);
                });
            });
        };

        const renderMasterOptions = (lane, masterCard) => {
            const masterSelect = masterCard.querySelector('[data-master-select]');
            const selectedValue = masterSelect.value;
            const subject = currentExam()?.subjects?.find((item) => String(item.id) === lane.querySelector('[data-subject-select]').value);
            const siblingValues = getMasterCards(lane)
                .filter((card) => card !== masterCard)
                .map((card) => card.querySelector('[data-master-select]')?.value)
                .filter(Boolean);

            masterSelect.innerHTML = '<option value="">Select master topic</option>';

            (subject?.master_topics || []).forEach((masterTopic) => {
                if (siblingValues.includes(String(masterTopic.id)) && String(masterTopic.id) !== selectedValue) {
                    return;
                }

                const option = document.createElement('option');
                option.value = masterTopic.id;
                option.textContent = `${masterTopic.name} (${masterTopic.question_count} bank)`;
                option.selected = String(masterTopic.id) === selectedValue;
                masterSelect.appendChild(option);
            });
        };

        const renderCategoryOptions = (masterCard, categories) => {
            getCategoryRows(masterCard).forEach((row) => {
                const select = row.querySelector('[data-category-select]');
                const selectedValue = select.value;
                const siblingValues = getCategoryRows(masterCard)
                    .filter((currentRow) => currentRow !== row)
                    .map((currentRow) => currentRow.querySelector('[data-category-select]')?.value)
                    .filter(Boolean);

                select.innerHTML = '<option value="">Select category topic</option>';

                categories.forEach((category) => {
                    if (siblingValues.includes(String(category.id)) && String(category.id) !== selectedValue) {
                        return;
                    }

                    const option = document.createElement('option');
                    option.value = category.id;
                    option.textContent = `${category.name} (${category.question_count} bank)`;
                    option.selected = String(category.id) === selectedValue;
                    select.appendChild(option);
                });
            });
        };

        const refreshMasterCard = (lane, masterCard, subjectTotal) => {
            renderMasterOptions(lane, masterCard);

            const subject = currentExam()?.subjects?.find((item) => String(item.id) === lane.querySelector('[data-subject-select]').value);
            const masterSelect = masterCard.querySelector('[data-master-select]');
            const masterCountInput = masterCard.querySelector('[data-master-question-count]');
            const addCategoryButton = masterCard.querySelector('[data-add-category]');
            const masterCopy = masterCard.querySelector('[data-master-copy]');
            const allocationBox = masterCard.querySelector('[data-master-allocation-box]');
            const masterTopic = (subject?.master_topics || []).find((item) => String(item.id) === masterSelect.value);

            const otherMasterSum = getMasterCards(lane)
                .filter((card) => card !== masterCard)
                .reduce((sum, card) => sum + masterQuestionCount(card), 0);
            const maxForThisMaster = Math.max(0, subjectTotal - otherMasterSum);
            masterCountInput.max = maxForThisMaster || '';
            clampInputValue(masterCountInput, maxForThisMaster);

            const currentMasterCount = masterQuestionCount(masterCard);

            if (!masterTopic) {
                addCategoryButton.disabled = true;
                setMessageState(masterCopy, 'default', 'Master topic select karne ke baad yahan available bank aur override rules dikhengi.');
                setMessageState(allocationBox, 'default', 'Category override summary yahan dikh jayegi.');
                return;
            }

            setMessageState(
                masterCopy,
                'default',
                `${masterTopic.name} bank: ${masterTopic.question_count} total | Easy ${masterTopic.difficulty_counts.easy}, Medium ${masterTopic.difficulty_counts.medium}, Hard ${masterTopic.difficulty_counts.hard}.`
            );

            if (subject?.is_math) {
                addCategoryButton.disabled = true;
                setMessageState(allocationBox, currentMasterCount ? 'success' : 'default', currentMasterCount ? `${masterTopic.name} ke ${currentMasterCount} questions maths rule ke hisaab se directly yahin se pull honge.` : 'Maths me category override disabled hai.');
                return;
            }

            const categories = masterTopic.categories || [];
            renderCategoryOptions(masterCard, categories);

            const selectedCategoryIds = getCategoryRows(masterCard).map((row) => row.querySelector('[data-category-select]')?.value).filter(Boolean);
            const unselectedCategories = categories.filter((category) => !selectedCategoryIds.includes(String(category.id)));
            addCategoryButton.disabled = !categories.length || !masterSelect.value || !unselectedCategories.length;

            getCategoryRows(masterCard).forEach((row) => {
                const input = row.querySelector('[data-category-question-count]');
                const select = row.querySelector('[data-category-select]');
                const help = row.querySelector('[data-category-help]');
                const category = categories.find((item) => String(item.id) === select.value);
                const otherCategorySum = getCategoryRows(masterCard)
                    .filter((currentRow) => currentRow !== row)
                    .reduce((sum, currentRow) => sum + categoryQuestionCount(currentRow), 0);
                const maxForThisCategory = Math.max(0, currentMasterCount - otherCategorySum);
                input.max = maxForThisCategory || '';
                clampInputValue(input, maxForThisCategory);
                help.textContent = category
                    ? `${category.name} bank: ${category.question_count} total | Easy ${category.difficulty_counts.easy}, Medium ${category.difficulty_counts.medium}, Hard ${category.difficulty_counts.hard}.`
                    : 'Category select karte hi bank details yahan dikhengi.';
            });

            const manualCategorySum = getCategoryRows(masterCard).reduce((sum, row) => sum + categoryQuestionCount(row), 0);
            const remaining = Math.max(0, currentMasterCount - manualCategorySum);

            if (!currentMasterCount) {
                setMessageState(allocationBox, 'default', 'Master-topic question count set karne ke baad category override summary yahan dikh jayegi.');
                return;
            }

            if (manualCategorySum > currentMasterCount) {
                setMessageState(allocationBox, 'error', `Category totals ${manualCategorySum} hain, jo master-topic total ${currentMasterCount} se zyada hain.`);
                return;
            }

            if (remaining > 0 && unselectedCategories.length > 0) {
                setMessageState(allocationBox, 'success', `Manual category total ${manualCategorySum}/${currentMasterCount} hai. Remaining ${remaining} questions unselected categories ke combined bank se random aayenge.`);
                return;
            }

            if (remaining > 0 && !unselectedCategories.length) {
                setMessageState(allocationBox, 'error', `Remaining ${remaining} questions bach rahe hain, lekin koi unselected category pool available nahi hai.`);
                return;
            }

            setMessageState(allocationBox, 'success', `Master override exact match hai. ${manualCategorySum}/${currentMasterCount} questions assigned.`);
        };

        const refreshSubjectLane = (lane, totalMockQuestions) => {
            const subjectSelect = lane.querySelector('[data-subject-select]');
            const subject = currentExam()?.subjects?.find((item) => String(item.id) === subjectSelect.value);
            const bankBox = lane.querySelector('[data-subject-bank-box]');
            const difficultyBox = lane.querySelector('[data-difficulty-box]');
            const allocationBox = lane.querySelector('[data-subject-allocation-box]');
            const addMasterButton = lane.querySelector('[data-add-master]');
            const subjectCountInput = lane.querySelector('[data-subject-question-count]');
            const currentSubjectCount = subjectQuestionCount(lane);

            const otherSubjectSum = getSubjectLanes()
                .filter((currentLane) => currentLane !== lane)
                .reduce((sum, currentLane) => sum + subjectQuestionCount(currentLane), 0);
            const maxForThisSubject = Math.max(0, totalMockQuestions - otherSubjectSum);
            subjectCountInput.max = maxForThisSubject || '';
            clampInputValue(subjectCountInput, maxForThisSubject);

            ['easy', 'medium', 'hard'].forEach((key) => {
                const input = lane.querySelector(`[data-difficulty="${key}"]`);
                const otherDifficultySum = ['easy', 'medium', 'hard']
                    .filter((currentKey) => currentKey !== key)
                    .reduce((sum, currentKey) => sum + difficultyCount(lane, currentKey), 0);
                const maxForThisDifficulty = Math.max(0, currentSubjectCount - otherDifficultySum);
                input.max = maxForThisDifficulty || '';
                clampInputValue(input, maxForThisDifficulty);
            });

            if (!subject) {
                lane.querySelector('[data-subject-title]').textContent = 'Subject Card';
                addMasterButton.disabled = true;
                setMessageState(bankBox, 'default', 'Subject select karte hi yahan available question bank counts dikh jayenge.');
                setMessageState(difficultyBox, 'default', 'Subject total set karne ke baad easy / medium / hard split summary yahan dikh jayegi.');
                setMessageState(allocationBox, 'default', 'Master topic override summary yahan dikh jayegi.');
                return;
            }

            lane.querySelector('[data-subject-title]').textContent = `${subject.name} Card`;
            setMessageState(
                bankBox,
                'default',
                `${subject.name} bank: ${subject.question_count} total | Easy ${subject.difficulty_counts.easy}, Medium ${subject.difficulty_counts.medium}, Hard ${subject.difficulty_counts.hard}.`
            );

            const easy = difficultyCount(lane, 'easy');
            const medium = difficultyCount(lane, 'medium');
            const hard = difficultyCount(lane, 'hard');
            const splitSum = easy + medium + hard;
            const splitRemaining = Math.max(0, currentSubjectCount - splitSum);

            if (!currentSubjectCount) {
                setMessageState(difficultyBox, 'default', 'Subject total set karne ke baad optional difficulty split summary yahan dikh jayegi.');
            } else if (splitSum > currentSubjectCount) {
                setMessageState(difficultyBox, 'error', `Easy + Medium + Hard total ${splitSum} hai, jo subject total ${currentSubjectCount} se zyada hai.`);
            } else if (!splitSum) {
                setMessageState(difficultyBox, 'success', `Koi difficulty number manually select nahi kiya gaya. ${currentSubjectCount} questions open difficulty pool se pull honge.`);
            } else if (splitRemaining > 0) {
                setMessageState(difficultyBox, 'success', `Difficulty numbers ${splitSum}/${currentSubjectCount} assigned hain. Remaining ${splitRemaining} questions open difficulty pool se pull honge.`);
            } else {
                setMessageState(difficultyBox, 'success', `Difficulty numbers exact match hain: Easy ${easy}, Medium ${medium}, Hard ${hard}.`);
            }

            const rule = typeRule();
            const masterCards = getMasterCards(lane);
            if (rule.maxMastersPerSubject !== Infinity && masterCards.length > rule.maxMastersPerSubject) {
                masterCards.slice(rule.maxMastersPerSubject).forEach((masterCard) => masterCard.remove());
            }

            const adjustedMasterCards = getMasterCards(lane);
            const selectedMasterIds = adjustedMasterCards.map((card) => card.querySelector('[data-master-select]')?.value).filter(Boolean);
            const allMasterTopics = subject.master_topics || [];
            const unselectedMasterTopics = allMasterTopics.filter((masterTopic) => !selectedMasterIds.includes(String(masterTopic.id)));

            addMasterButton.disabled = (
                (rule.maxMastersPerSubject !== Infinity && adjustedMasterCards.length >= rule.maxMastersPerSubject)
                || !unselectedMasterTopics.length
            );

            const manualMasterSum = adjustedMasterCards.reduce((sum, masterCard) => sum + masterQuestionCount(masterCard), 0);
            const subjectRemaining = Math.max(0, currentSubjectCount - manualMasterSum);

            adjustedMasterCards.forEach((masterCard) => refreshMasterCard(lane, masterCard, currentSubjectCount));

            if (!currentSubjectCount) {
                setMessageState(allocationBox, 'default', 'Subject total set karne ke baad master override summary yahan dikh jayegi.');
                return;
            }

            if (currentSubjectCount > maxForThisSubject) {
                setMessageState(allocationBox, 'error', `Yeh subject max ${maxForThisSubject} questions tak hi ja sakta hai, warna complete mock total exceed ho jayega.`);
                return;
            }

            if (manualMasterSum > currentSubjectCount) {
                setMessageState(allocationBox, 'error', `Master totals ${manualMasterSum} hain, jo subject total ${currentSubjectCount} se zyada hain.`);
                return;
            }

            if (currentMockType() === 'topic' && selectedMasterIds.length !== 1) {
                setMessageState(allocationBox, 'error', 'Topic mock me exactly one master topic override required hai.');
                return;
            }

            if (currentMockType() === 'topic' && manualMasterSum !== currentSubjectCount) {
                setMessageState(allocationBox, 'error', `Topic mock me selected master-topic total ${currentSubjectCount} ke subject total ke exactly equal hona chahiye.`);
                return;
            }

            if (!adjustedMasterCards.length) {
                setMessageState(allocationBox, 'success', `Koi manual master override nahi diya gaya. ${currentSubjectCount} questions ${subject.name} ke saare master-topic bank se random pull honge.`);
                return;
            }

            if (subjectRemaining > 0 && unselectedMasterTopics.length > 0) {
                setMessageState(allocationBox, 'success', `Manual master total ${manualMasterSum}/${currentSubjectCount} hai. Remaining ${subjectRemaining} questions unselected master topics ke combined bank se random aayenge.`);
                return;
            }

            if (subjectRemaining > 0 && !unselectedMasterTopics.length) {
                setMessageState(allocationBox, 'error', `Remaining ${subjectRemaining} questions bach rahe hain, lekin koi unselected master pool available nahi hai.`);
                return;
            }

            setMessageState(allocationBox, 'success', `Subject override exact match hai. ${manualMasterSum}/${currentSubjectCount} questions assigned.`);
        };

        const serializeState = () => ({
            subjects: getSubjectLanes().map((lane) => ({
                subject_id: Number.parseInt(lane.querySelector('[data-subject-select]')?.value || '0', 10) || 0,
                question_count: subjectQuestionCount(lane),
                difficulty: {
                    easy: difficultyCount(lane, 'easy'),
                    medium: difficultyCount(lane, 'medium'),
                    hard: difficultyCount(lane, 'hard'),
                },
                masters: getMasterCards(lane).map((masterCard) => ({
                    master_topic_id: Number.parseInt(masterCard.querySelector('[data-master-select]')?.value || '0', 10) || 0,
                    question_count: masterQuestionCount(masterCard),
                    categories: getCategoryRows(masterCard).map((row) => ({
                        category_topic_id: Number.parseInt(row.querySelector('[data-category-select]')?.value || '0', 10) || 0,
                        question_count: categoryQuestionCount(row),
                    })),
                })),
            })),
        });

        const renderPreview = () => {
            document.querySelector('[data-preview-core]').innerHTML = `
                <p><span class="text-slate-400">Mock:</span> ${mockNameInput.value.trim() || 'Not set'}</p>
                <p><span class="text-slate-400">Exam:</span> ${currentExam()?.name || 'Not set'}</p>
                <p><span class="text-slate-400">Type:</span> ${mockTypes.find((item) => item.value === currentMockType())?.label || 'Not set'}</p>
                <p><span class="text-slate-400">Questions:</span> ${currentMockTotal()}</p>
                <p><span class="text-slate-400">Time:</span> ${mockDurationInput.value || 0} minutes</p>
                <p><span class="text-slate-400">Marks:</span> ${currentMarkPerQuestion() || 0} / question${negativeMarkEnabledInput.checked ? ` | -${currentNegativeMark() || 0} wrong` : ' | no wrong negative'} | Option E = 0 | -${currentUnselectedPenalty() || 0} blank</p>
            `;

            document.querySelector('[data-preview-order]').innerHTML = currentOrderMode() === 'subject_ordered'
                ? '<p>Subject-wise Order active hai.</p><p class="text-slate-400">Subject card order maintain hoga. Har subject ke andar master-topic level randomization hardcoded rahegi.</p>'
                : '<p>Random Shuffle active hai.</p><p class="text-slate-400">Final selected questions globally random order me distribute honge.</p>';

            const lanes = getSubjectLanes();
            const previewLanes = document.querySelector('[data-preview-lanes]');

            if (!lanes.length) {
                previewLanes.innerHTML = '<p class="text-slate-300">No subject cards yet.</p>';
                return;
            }

            previewLanes.innerHTML = lanes.map((lane, laneIndex) => {
                const subjectName = lane.querySelector('[data-subject-select]')?.selectedOptions?.[0]?.textContent || 'Unselected subject';
                const subjectCount = subjectQuestionCount(lane);
                const easy = difficultyCount(lane, 'easy');
                const medium = difficultyCount(lane, 'medium');
                const hard = difficultyCount(lane, 'hard');
                const masters = getMasterCards(lane).map((masterCard) => {
                    const masterName = masterCard.querySelector('[data-master-select]')?.selectedOptions?.[0]?.textContent || 'Unselected master topic';
                    const masterCount = masterQuestionCount(masterCard);
                    const categories = getCategoryRows(masterCard).map((row) => {
                        const categoryName = row.querySelector('[data-category-select]')?.selectedOptions?.[0]?.textContent || 'Unselected category';
                        return `${categoryName} (${categoryQuestionCount(row)})`;
                    });

                    return `<li>${masterName} (${masterCount})${categories.length ? ` -> ${categories.join(', ')}` : ''}</li>`;
                }).join('');

                return `
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                        <p class="font-semibold text-white">Subject ${laneIndex + 1}: ${subjectName} (${subjectCount})</p>
                        <p class="mt-2 text-xs text-slate-300">Difficulty: Easy ${easy}, Medium ${medium}, Hard ${hard}${easy + medium + hard === 0 ? ' | Open pool only' : ''}</p>
                        ${masters ? `<ul class="mt-3 space-y-1 text-xs text-slate-300">${masters}</ul>` : '<p class="mt-3 text-xs text-slate-400">No manual master override. Entire subject will use random master-topic mix.</p>'}
                    </div>
                `;
            }).join('');
        };

        const renderSummary = () => {
            document.querySelector('[data-summary-name]').textContent = mockNameInput.value.trim() || 'Not set';

            const exam = currentExam();
            const type = mockTypes.find((item) => item.value === currentMockType());
            document.querySelector('[data-summary-context]').textContent = exam || type
                ? `${exam ? exam.name : 'No exam'} | ${type ? type.label : 'No type'}`
                : 'Exam aur mock type abhi pending hain.';

            const orderLabel = orderModes.find((item) => item.value === currentOrderMode())?.label || 'Random Shuffle';
            const scoringLabel = `${currentMarkPerQuestion() || 0} mark/Q${negativeMarkEnabledInput.checked ? ` | -${currentNegativeMark() || 0} wrong` : ' | no wrong negative'} | Option E 0 | -${currentUnselectedPenalty() || 0} blank`;
            document.querySelector('[data-summary-meta]').textContent = `${currentMockTotal()} questions | ${mockDurationInput.value || 0} minutes | ${orderLabel} | ${scoringLabel}`;
            document.querySelector('[data-summary-comment]').textContent = mockCommentInput.value.trim() || 'No comment added.';
            syncScoringControls();

            const subjectTotal = getSubjectLanes().reduce((sum, lane) => sum + subjectQuestionCount(lane), 0);
            const remaining = Math.max(0, currentMockTotal() - subjectTotal);

            if (!currentMockTotal()) {
                setMessageState(builderAllocationStatus, 'default', 'Total mock questions set karne ke baad subject allocation cap yahan live dikhega.');
            } else if (subjectTotal !== currentMockTotal()) {
                setMessageState(builderAllocationStatus, 'error', `Subject totals ka sum ${subjectTotal}/${currentMockTotal()} hai. Final save ke liye exact match zaroori hai. Remaining gap ${remaining}.`);
            } else {
                setMessageState(builderAllocationStatus, 'success', `Subject totals exact match hain. ${subjectTotal}/${currentMockTotal()} questions allocated.`);
            }

            const laneSummary = document.querySelector('[data-summary-lanes]');
            const lanes = getSubjectLanes();
            if (!lanes.length) {
                laneSummary.innerHTML = '<p>No subject cards yet.</p>';
            } else {
                laneSummary.innerHTML = lanes.map((lane, index) => {
                    const subjectName = lane.querySelector('[data-subject-select]')?.selectedOptions?.[0]?.textContent || 'Unselected subject';
                    const subjectCount = subjectQuestionCount(lane);
                    const easy = difficultyCount(lane, 'easy');
                    const medium = difficultyCount(lane, 'medium');
                    const hard = difficultyCount(lane, 'hard');
                    return `<div class="rounded-xl border border-white/10 bg-slate-950/40 px-3 py-3"><p class="font-semibold text-white">Subject ${index + 1}: ${subjectName} (${subjectCount})</p><p class="mt-1 text-xs text-slate-300">Easy ${easy}, Medium ${medium}, Hard ${hard}${easy + medium + hard === 0 ? ' | Open pool only' : ''}</p></div>`;
                }).join('');
            }

            builderStateInput.value = JSON.stringify(serializeState());
            renderPreview();
        };

        const buildCategoryRow = (masterCard, initialRow = null) => {
            const template = document.getElementById('category-topic-template');
            const fragment = template.content.cloneNode(true);
            const row = fragment.querySelector('[data-category-row]');

            row.querySelector('[data-remove-category]').addEventListener('click', () => {
                row.remove();
                updateSummary();
            });

            row.querySelector('[data-category-question-count]').addEventListener('input', updateSummary);
            row.querySelector('[data-category-select]').addEventListener('change', updateSummary);

            masterCard.querySelector('[data-category-container]').appendChild(fragment);

            if (initialRow) {
                row.querySelector('[data-category-select]').value = String(initialRow.category_topic_id || '');
                row.querySelector('[data-category-question-count]').value = initialRow.question_count || '';
            }

            updateSummary();
        };

        const populateMasterCard = (lane, masterCard, initialMaster = null) => {
            masterCard.querySelector('[data-remove-master]').addEventListener('click', () => {
                masterCard.remove();
                updateSummary();
            });

            masterCard.querySelector('[data-master-question-count]').addEventListener('input', updateSummary);
            masterCard.querySelector('[data-master-select]').addEventListener('change', () => {
                masterCard.querySelector('[data-category-container]').innerHTML = '';
                updateSummary();
            });

            masterCard.querySelector('[data-add-category]').addEventListener('click', () => {
                const subject = currentExam()?.subjects?.find((item) => String(item.id) === lane.querySelector('[data-subject-select]').value);
                const masterTopic = (subject?.master_topics || []).find((item) => String(item.id) === masterCard.querySelector('[data-master-select]').value);
                if (!masterTopic || subject?.is_math) {
                    return;
                }

                buildCategoryRow(masterCard);
            });

            if (initialMaster) {
                masterCard.querySelector('[data-master-select]').value = String(initialMaster.master_topic_id || '');
                masterCard.querySelector('[data-master-question-count]').value = initialMaster.question_count || '';
                (initialMaster.categories || []).forEach((category) => buildCategoryRow(masterCard, category));
            }
        };

        const buildMasterCard = (lane, initialMaster = null) => {
            const rule = typeRule();
            if (rule.maxMastersPerSubject !== Infinity && getMasterCards(lane).length >= rule.maxMastersPerSubject) {
                return;
            }

            const template = document.getElementById('master-topic-template');
            const fragment = template.content.cloneNode(true);
            const card = fragment.querySelector('[data-master-card]');

            lane.querySelector('[data-master-container]').appendChild(fragment);
            populateMasterCard(lane, lane.querySelector('[data-master-container]').lastElementChild, initialMaster);
            updateSummary();
        };

        const buildSubjectLane = (initialLane = null) => {
            const rule = typeRule();
            if (!currentExam() || !currentMockType() || (rule.maxSubjects !== Infinity && getSubjectLanes().length >= rule.maxSubjects)) {
                return;
            }

            const template = document.getElementById('subject-lane-template');
            const fragment = template.content.cloneNode(true);
            const lane = fragment.querySelector('[data-subject-lane]');

            lane.querySelector('[data-remove-subject]').addEventListener('click', () => {
                lane.remove();
                updateSummary();
            });

            lane.querySelector('[data-subject-select]').addEventListener('change', () => {
                lane.querySelector('[data-master-container]').innerHTML = '';
                updateSummary();
            });

            lane.querySelector('[data-subject-question-count]').addEventListener('input', updateSummary);
            ['easy', 'medium', 'hard'].forEach((key) => {
                lane.querySelector(`[data-difficulty="${key}"]`).addEventListener('input', updateSummary);
            });

            lane.querySelector('[data-add-master]').addEventListener('click', () => buildMasterCard(lane));

            subjectLanes.appendChild(fragment);
            const insertedLane = subjectLanes.lastElementChild;

            if (initialLane) {
                insertedLane.querySelector('[data-subject-select]').value = String(initialLane.subject_id || '');
                insertedLane.querySelector('[data-subject-question-count]').value = initialLane.question_count || '';
                insertedLane.querySelector('[data-difficulty="easy"]').value = initialLane.difficulty?.easy || '';
                insertedLane.querySelector('[data-difficulty="medium"]').value = initialLane.difficulty?.medium || '';
                insertedLane.querySelector('[data-difficulty="hard"]').value = initialLane.difficulty?.hard || '';
                (initialLane.masters || []).forEach((master) => buildMasterCard(insertedLane, master));
            }

            updateSummary();
        };

        const hydrateInitialState = () => {
            const persisted = initialMockState || null;
            if (!persisted) {
                return;
            }

            examSelect.value = String(persisted.taxonomy_exam_id || '');
            mockTypeSelect.value = persisted.mock_type || '';
            mockNameInput.value = persisted.name || '';
            mockTotalQuestionsInput.value = persisted.total_questions || '';
            mockDurationInput.value = persisted.duration_minutes || '';
            mockMarkPerQuestionInput.value = persisted.mark_per_question || '';
            negativeMarkEnabledInput.checked = Boolean(Number(persisted.negative_mark_enabled ?? 0) || persisted.negative_mark_enabled === true);
            negativeMarkInput.value = persisted.negative_mark || '';
            unselectedPenaltyInput.value = persisted.unselected_penalty || '';
            mockCommentInput.value = persisted.comment || '';
            document.querySelector(`input[name="order_mode"][value="${persisted.order_mode || 'random'}"]`)?.click();

            const subjects = persisted.builder_state?.subjects || [];
            subjects.forEach((subject) => buildSubjectLane({
                subject_id: subject.subject_id,
                question_count: subject.question_count,
                difficulty: {
                    easy: subject.difficulty_targets?.easy || 0,
                    medium: subject.difficulty_targets?.medium || 0,
                    hard: subject.difficulty_targets?.hard || 0,
                },
                masters: (subject.masters || []).map((master) => ({
                    master_topic_id: master.master_topic_id,
                    question_count: master.question_count,
                    categories: master.categories || [],
                })),
            }));
        };

        const updateSummary = () => {
            renderSubjectOptions();
            syncBuilderAccess();
            updateTypeCopy();
            updatePublishRuleCopy();

            const totalMockQuestions = currentMockTotal();
            getSubjectLanes().forEach((lane) => refreshSubjectLane(lane, totalMockQuestions));
            builderEmptyState.classList.toggle('hidden', getSubjectLanes().length > 0);
            renderSummary();
        };

        examSelect.addEventListener('change', () => {
            subjectLanes.innerHTML = '';
            updateSummary();
        });
        mockTypeSelect.addEventListener('change', () => {
            if (currentMockType() === 'topic' && getSubjectLanes().length > 1) {
                getSubjectLanes().slice(1).forEach((lane) => lane.remove());
            }
            updateSummary();
        });
        [mockNameInput, mockTotalQuestionsInput, mockDurationInput, mockMarkPerQuestionInput, negativeMarkInput, unselectedPenaltyInput, mockCommentInput].forEach((input) => input.addEventListener('input', updateSummary));
        negativeMarkEnabledInput.addEventListener('change', updateSummary);
        document.querySelectorAll('input[name="order_mode"]').forEach((input) => input.addEventListener('change', updateSummary));
        addSubjectLaneButton.addEventListener('click', () => buildSubjectLane());
        document.getElementById('open-preview').addEventListener('click', renderPreview);
        form.addEventListener('submit', () => {
            builderStateInput.value = JSON.stringify(serializeState());
        });

        hydrateInitialState();
        if (!initialMockState) {
            document.querySelector('input[name="order_mode"][value="random"]')?.click();
        }
        updateSummary();
    </script>
</x-layouts.admin>
