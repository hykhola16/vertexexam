<x-layouts.admin title="Weakness Review" eyebrow="Logic Audit" heading="Weakness system review" subheading="Track manual parameters, temporary fallbacks, and implementation choices that still need product-level validation.">
    <div class="grid gap-6 lg:grid-cols-4">
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['masters_total'] }}</strong><span class="muted">Total master topics</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['categories_total'] }}</strong><span class="muted">Total category topics</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['categories_under_target'] }}</strong><span class="muted">Categories with {{ $defaultIdeal }} or fewer active questions</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['questions_missing_expected_time'] }}</strong><span class="muted">Questions using expected-time fallback</span></div>
        <div class="admin-chip-tile admin-card"><strong>{{ $stats['sectional_mocks_missing_scope'] }}</strong><span class="muted">Sectional mocks missing primary scope</span></div>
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
                        <pre class="admin-safe-pre mt-3 text-xs leading-6 text-slate-300">{{ $parameter['value'] }}</pre>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-[1.2fr,0.8fr]" style="margin-top:18px;">
        <section class="admin-card">
            <div class="admin-section-copy">
                <h3>Categories Needing Coverage Review</h3>
                <p class="muted">These live taxonomy categories have thin active question coverage. Review and expand them from question management.</p>
            </div>
            <div class="admin-table-wrap" style="margin-top:18px;">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Master Topic</th>
                            <th>Subject</th>
                            <th>Exam</th>
                            <th>Active Questions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($categoriesNeedingCoverageReview as $category)
                            <tr>
                                <td>{{ $category->name }}</td>
                                <td>{{ $category->masterTopic?->name ?? 'N/A' }}</td>
                                <td>{{ $category->masterTopic?->subject?->name ?? 'N/A' }}</td>
                                <td>{{ $category->masterTopic?->subject?->exam?->name ?? 'N/A' }}</td>
                                <td>{{ $category->active_questions_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="admin-empty">
                                        <strong>No live categories are under the current review threshold.</strong>
                                        <span class="muted">Question coverage looks healthier right now.</span>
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
