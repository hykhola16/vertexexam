<x-layouts.admin title="Weakness Review" eyebrow="Logic Audit" heading="Weakness system review" subheading="Track manual parameters, temporary fallbacks, and implementation choices that still need product-level validation.">
    <div class="grid gap-6 lg:grid-cols-4">
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['topics_total'] }}</strong><span class="muted">Total topics</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['topics_using_default_ideal'] }}</strong><span class="muted">Topics still at default ideal {{ $defaultIdeal }}</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['questions_missing_expected_time'] }}</strong><span class="muted">Questions using expected-time fallback</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['sectional_mocks_missing_generated_type'] }}</strong><span class="muted">Sectional mocks missing generated_type</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['coverage_rows_without_last_practice'] }}</strong><span class="muted">Coverage rows with no practice date</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['coverage_rows_with_practice_data'] }}</strong><span class="muted">Coverage rows with practice history</span></div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2" style="margin-top:18px;">
        <section class="admin-card">
            <div class="admin-section-copy">
                <h3>Implementation Decisions</h3>
                <p class="muted">These are active product decisions or safe fallbacks currently used by the engine.</p>
            </div>
            <div class="mt-5 space-y-4">
                @foreach ($implementationDecisions as $decision)
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-sm font-semibold text-white">{{ $decision['title'] }}</p>
                        <p class="mt-2 text-sm text-slate-300">{{ $decision['value'] }}</p>
                        <p class="mt-3 text-xs text-orange-200/85">Review needed: {{ $decision['review_needed'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="admin-card">
            <div class="admin-section-copy">
                <h3>Config Snapshot</h3>
                <p class="muted">Current tunable values loaded from weakness configs.</p>
            </div>
            <div class="mt-5 grid gap-3">
                @foreach ($parameterCards as $parameter)
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-sm font-semibold text-white">{{ $parameter['label'] }}</p>
                        <pre class="mt-3 overflow-x-auto text-xs leading-6 text-slate-300">{{ $parameter['value'] }}</pre>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-[1.2fr,0.8fr]" style="margin-top:18px;">
        <section class="admin-card">
            <div class="admin-section-copy">
                <h3>Topics Needing Manual Density Review</h3>
                <p class="muted">These topics still use the default ideal question count. Review and tune them from Topic Management.</p>
            </div>
            <div class="admin-table-wrap" style="margin-top:18px;">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Topic</th>
                            <th>Subject</th>
                            <th>Exam</th>
                            <th>Ideal Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($topicsUsingDefaultIdeal as $topic)
                            <tr>
                                <td>{{ $topic->name }}</td>
                                <td>{{ $topic->subject?->name ?? 'N/A' }}</td>
                                <td>{{ $topic->subject?->exam?->name ?? 'N/A' }}</td>
                                <td>{{ $topic->ideal_question_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <div class="admin-empty">
                                        <strong>No topics are using the default ideal count.</strong>
                                        <span class="muted">Manual density calibration is in better shape now.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="admin-card">
            <div class="admin-section-copy">
                <h3>Improvement Advice</h3>
                <p class="muted">Recommended next refinements before this engine drives deeper personalization.</p>
            </div>
            <div class="mt-5 space-y-3">
                @foreach ($advice as $item)
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">{{ $item }}</div>
                @endforeach
            </div>
        </section>
    </div>
</x-layouts.admin>
