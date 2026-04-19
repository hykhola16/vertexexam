<x-layouts.admin title="Mock Manager" eyebrow="Testing" heading="Mock manager" subheading="Testing library, builder state, release controls, aur attempt quality review ko ek operational workspace me combine karo.">
    @php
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

    <div class="admin-control-grid mock-manager-grid">
        <div class="admin-control-main">
            <div class="admin-card">
                <div class="admin-section-head">
                    <div class="admin-section-copy">
                        <h3>Mock Filters</h3>
                        <p class="muted">Active, draft, high-attempt aur zero-attempt mocks ko yahin se quickly narrow down karo.</p>
                    </div>
                </div>

                <form method="GET" action="{{ route('admin.mocks.index') }}" class="question-bank-filter-grid">
                    <label class="admin-filter-field admin-filter-grow">
                        <span>Search</span>
                        <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mock title, code, exam, subject, ID">
                    </label>
                    <label class="admin-filter-field">
                        <span>Exam</span>
                        <select name="exam_id">
                            <option value="">All</option>
                            @foreach ($data['options']['exams'] as $exam)
                                <option value="{{ $exam->id }}" @selected((string) ($filters['exam_id'] ?? '') === (string) $exam->id)>{{ $exam->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Type</span>
                        <select name="type">
                            <option value="">All</option>
                            @foreach (['full', 'sectional'] as $type)
                                <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ ucfirst($type) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Status</span>
                        <select name="status">
                            <option value="">All</option>
                            @foreach (['draft', 'active', 'inactive', 'archived'] as $status)
                                <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Visibility</span>
                        <select name="visibility">
                            <option value="">All</option>
                            @foreach (['all' => 'All', 'trial' => 'Trial', 'premium' => 'Premium'] as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['visibility'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>View</span>
                        <select name="view">
                            <option value="all" @selected(($filters['view'] ?? 'all') === 'all')>All Mocks</option>
                            <option value="active" @selected(($filters['view'] ?? '') === 'active')>Active</option>
                            <option value="draft" @selected(($filters['view'] ?? '') === 'draft')>Draft</option>
                            <option value="archived" @selected(($filters['view'] ?? '') === 'archived')>Archived</option>
                            <option value="high_attempt" @selected(($filters['view'] ?? '') === 'high_attempt')>High Attempt</option>
                            <option value="zero_attempt" @selected(($filters['view'] ?? '') === 'zero_attempt')>Zero Attempt</option>
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Sort</span>
                        <select name="sort">
                            <option value="updated_desc" @selected(($filters['sort'] ?? 'updated_desc') === 'updated_desc')>Recently Updated</option>
                            <option value="title" @selected(($filters['sort'] ?? '') === 'title')>Title</option>
                            <option value="attempts" @selected(($filters['sort'] ?? '') === 'attempts')>Attempts</option>
                            <option value="avg_score" @selected(($filters['sort'] ?? '') === 'avg_score')>Avg Score</option>
                            <option value="updated_asc" @selected(($filters['sort'] ?? '') === 'updated_asc')>Oldest Updated</option>
                        </select>
                    </label>
                    <div class="question-bank-filter-actions">
                        <div class="admin-filter-hint">Mock library ko release health, attempt density aur score signal ke saath review karo.</div>
                        <div class="admin-inline compact">
                            <button class="btn" type="submit">Apply Filters</button>
                            <a class="btn ghost" href="{{ route('admin.mocks.index') }}">Reset</a>
                        </div>
                    </div>
                </form>
            </div>

            <div class="admin-card action-card">
                <div class="admin-inline split">
                    <div>
                        <h3 style="margin:0;">Mock Library</h3>
                        <div class="muted">{{ $data['mocks']->total() }} mocks matched. Builder, release aur performance review ke liye yeh primary working area hai.</div>
                    </div>
                    <div class="admin-inline compact">
                        <a class="btn" href="{{ route('admin.mocks.create') }}">Create Mock</a>
                        <a class="btn ghost" href="{{ route('admin.questions.index') }}">Open Question Bank</a>
                    </div>
                </div>
            </div>

            <div class="admin-card info-card">
                <div class="admin-table-wrap">
                    <table class="admin-table question-bank-table">
                        <thead>
                            <tr>
                                <th>Mock</th>
                                <th>Config</th>
                                <th>Performance</th>
                                <th>Updated</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($data['mocks'] as $mock)
                                <tr>
                                    <td>
                                        <strong>{{ $mock->title }}</strong>
                                        <div class="list-meta">#{{ $mock->id }}{{ $mock->code ? ' | '.$mock->code : '' }} | {{ $mock->resolved_exam_name ?: 'No exam' }}</div>
                                        <div class="list-meta">{{ ucfirst($mock->type ?: $mock->mode) }}{{ $mock->subject_name ? ' | '.$mock->subject_name : '' }}</div>
                                    </td>
                                    <td>
                                        <div>{{ $mock->question_count }} questions | {{ $mock->duration_minutes }} min</div>
                                        <div class="list-meta">Neg: {{ $mock->negative_mark }} | Visibility: {{ ucfirst($mock->visibility ?: 'all') }}</div>
                                        <div class="list-meta">Status: {{ ucfirst($mock->status ?: 'draft') }}{{ $mock->release_at ? ' | Release '.\Carbon\Carbon::parse($mock->release_at)->format('d M H:i') : '' }}</div>
                                    </td>
                                    <td>
                                        <div>{{ $mock->attempts_count }} attempts</div>
                                        <div class="list-meta">Avg score {{ $mock->avg_score }}</div>
                                        <div class="list-meta">Accuracy {{ $mock->avg_accuracy }}% | Completion {{ $mock->avg_completion_rate }}%</div>
                                    </td>
                                    <td>
                                        <div>{{ \Carbon\Carbon::parse($mock->updated_at)->format('d M Y') }}</div>
                                        <div class="list-meta">{{ \Carbon\Carbon::parse($mock->updated_at)->format('H:i') }}</div>
                                    </td>
                                    <td>
                                        <div class="admin-table-actions">
                                            <a class="btn ghost small" href="{{ route('admin.mocks.edit', $mock) }}">Builder</a>
                                            <form method="POST" action="{{ route('admin.mocks.duplicate', $mock) }}">
                                                @csrf
                                                <button class="btn ghost small" type="submit">Duplicate</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.mocks.status', $mock) }}">
                                                @csrf
                                                <input type="hidden" name="status" value="{{ ($mock->status ?: 'draft') === 'active' ? 'inactive' : 'active' }}">
                                                <button class="btn ghost small" type="submit">{{ ($mock->status ?: 'draft') === 'active' ? 'Deactivate' : 'Activate' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.mocks.status', $mock) }}">
                                                @csrf
                                                <input type="hidden" name="status" value="archived">
                                                <button class="btn ghost small" type="submit">Archive</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="admin-empty">
                                            <strong>No mocks matched.</strong>
                                            <span class="muted">Filters reset karo ya naya mock create karke testing library ko grow karo.</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="admin-pagination">{{ $data['mocks']->links() }}</div>
            </div>
        </div>

        <div class="admin-control-side mock-manager-side">
            <div class="admin-card info-card">
                <div class="admin-form-heading">
                    <h4>Manager Snapshot</h4>
                    <p>Live testing pulse aur attempt quality signals side rail me ready hain.</p>
                </div>
                <div class="admin-card-stack compact mock-kpi-stack">
                    @foreach ($data['cards'] as $card)
                        <div class="admin-chip-tile">
                            <strong>{{ $card['value'] }}</strong>
                            <span class="muted">{{ $card['title'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="admin-card action-card">
                <div class="admin-form-heading">
                    <h4>Quick Actions</h4>
                    <p>Testing ops ke most common next steps yahin se jump karo.</p>
                </div>
                <div class="admin-action-stack">
                    <a class="btn" href="{{ route('admin.mocks.create') }}">Create Mock</a>
                    <a class="btn ghost" href="{{ route('admin.questions.index') }}">Open Question Bank</a>
                    @if (Route::has('admin.testing.analytics'))
                        <a class="btn ghost" href="{{ route('admin.testing.analytics') }}">Open Analytics Control</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-layouts.admin>
