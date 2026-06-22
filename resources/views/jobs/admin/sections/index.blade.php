@php
    $toneColors = [
        'purple' => ['bg' => '#F3E8FF', 'text' => '#6D28D9'],
        'green' => ['bg' => '#DCFCE7', 'text' => '#15803D'],
        'blue' => ['bg' => '#DBEAFE', 'text' => '#2563EB'],
        'orange' => ['bg' => '#FFEDD5', 'text' => '#EA580C'],
        'red' => ['bg' => '#FEE2E2', 'text' => '#DC2626'],
        'gray' => ['bg' => '#F1F5F9', 'text' => '#475569'],
    ];

    $pillKeys = ['publish', 'verification', 'featured', 'pinned', 'public', 'status', 'kind'];
    $rowsCollection = collect($rows->items());
    $hasRows = $rowsCollection->isNotEmpty();
    $hasActions = $rowsCollection->contains(fn ($row) => filled(data_get($row, 'actions')));
    $showOrganizationForms = ($workspaceSection ?? '') === 'organizations';
@endphp

<x-layouts.jobs-admin :title="$workspaceMeta['title']" :sidebar-items="$sidebarItems">
    <style>
        .jobs-workspace {
            display: grid;
            gap: 18px;
        }
        .jobs-workspace-header,
        .jobs-workspace-card,
        .jobs-workspace-tablecard {
            background: #FFFFFF;
            border: 1px solid #ECEFFA;
            border-radius: 24px;
            box-shadow: 0 12px 30px rgba(31, 41, 55, 0.04);
        }
        .jobs-workspace-header {
            padding: 24px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }
        .jobs-workspace-eyebrow {
            margin: 0 0 6px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            color: #7C3AED;
        }
        .jobs-workspace-title {
            margin: 0 0 8px;
            font-size: 30px;
            line-height: 1.12;
            color: #0F172A;
            font-weight: 800;
        }
        .jobs-workspace-subtitle {
            margin: 0;
            max-width: 760px;
            font-size: 14px;
            line-height: 1.65;
            color: #64748B;
        }
        .jobs-workspace-toolbar {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .jobs-workspace-alert {
            margin: 18px 0 0;
            padding: 14px 16px;
            border-radius: 16px;
            border: 1px solid #DDE7FF;
            background: #F8FBFF;
            color: #334155;
            font-size: 13px;
            line-height: 1.6;
        }
        .jobs-workspace-btn {
            min-height: 44px;
            padding: 0 18px;
            border-radius: 14px;
            border: 1px solid #E5E7EB;
            background: #FFFFFF;
            color: #0F172A;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
        }
        .jobs-workspace-btn--primary {
            border-color: transparent;
            background: linear-gradient(135deg, #4F1FD6 0%, #6D28D9 100%);
            color: #FFFFFF;
            box-shadow: 0 12px 24px rgba(91, 33, 182, 0.22);
        }
        .jobs-workspace-topbar {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 18px;
            align-items: stretch;
        }
        .jobs-workspace-searchcard {
            padding: 18px;
        }
        .jobs-workspace-mastergrid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        .jobs-workspace-mastercard {
            padding: 18px;
            display: grid;
            gap: 16px;
        }
        .jobs-workspace-masterhead {
            display: grid;
            gap: 6px;
        }
        .jobs-workspace-mastereyebrow {
            margin: 0;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.3px;
            text-transform: uppercase;
            color: #7C3AED;
        }
        .jobs-workspace-mastertitle {
            margin: 0;
            font-size: 18px;
            line-height: 1.2;
            font-weight: 800;
            color: #0F172A;
        }
        .jobs-workspace-mastercopy {
            margin: 0;
            font-size: 13px;
            line-height: 1.65;
            color: #64748B;
        }
        .jobs-workspace-masterform {
            display: grid;
            gap: 14px;
        }
        .jobs-workspace-field {
            display: grid;
            gap: 8px;
        }
        .jobs-workspace-field__label {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
        }
        .jobs-workspace-field__input,
        .jobs-workspace-field__select {
            width: 100%;
            min-height: 46px;
            border: 1px solid #E5EAF5;
            border-radius: 14px;
            padding: 0 14px;
            background: #FFFFFF;
            color: #0F172A;
            font-size: 14px;
        }
        .jobs-workspace-field__input:focus,
        .jobs-workspace-field__select:focus {
            outline: none;
            border-color: #7C3AED;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.10);
        }
        .jobs-workspace-field__hint {
            margin: 0;
            font-size: 12px;
            line-height: 1.5;
            color: #64748B;
        }
        .jobs-workspace-field__error {
            margin: 0;
            font-size: 12px;
            font-weight: 600;
            color: #DC2626;
        }
        .jobs-workspace-formrow {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .jobs-workspace-masteractions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .jobs-workspace-btn--full {
            width: 100%;
        }
        .jobs-workspace-searchform {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
        }
        .jobs-workspace-searchinput {
            flex: 1;
            min-width: 240px;
            height: 46px;
            border-radius: 14px;
            border: 1px solid #E5EAF5;
            background: #FFFFFF;
            padding: 0 14px;
            font-size: 14px;
            color: #334155;
        }
        .jobs-workspace-cardrow {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .jobs-workspace-stat {
            padding: 18px;
        }
        .jobs-workspace-stat__label {
            margin: 0 0 10px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #7C8DB5;
        }
        .jobs-workspace-stat__value {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 0 14px;
            border-radius: 999px;
            font-size: 20px;
            font-weight: 800;
        }
        .jobs-workspace-tablecard {
            overflow: hidden;
        }
        .jobs-workspace-tablehead {
            padding: 18px 18px 0;
        }
        .jobs-workspace-tabletitle {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
            color: #0F172A;
        }
        .jobs-workspace-tablemeta {
            margin: 6px 0 0;
            font-size: 13px;
            color: #64748B;
        }
        .jobs-workspace-tablewrap {
            overflow-x: auto;
            width: 100%;
            padding: 18px;
        }
        .jobs-workspace-table {
            width: 100%;
            min-width: 980px;
            border-collapse: separate;
            border-spacing: 0;
        }
        .jobs-workspace-table th {
            padding: 13px 14px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.4px;
            color: #7C8DB5;
            text-transform: uppercase;
            text-align: left;
            border-bottom: 1px solid #EDF1F8;
            white-space: nowrap;
        }
        .jobs-workspace-table td {
            padding: 15px 14px;
            font-size: 13px;
            color: #334155;
            border-bottom: 1px solid #F1F4FA;
            vertical-align: top;
        }
        .jobs-workspace-table tr:last-child td {
            border-bottom: 0;
        }
        .jobs-workspace-primary {
            font-size: 14px;
            font-weight: 700;
            color: #0F172A;
            line-height: 1.4;
        }
        .jobs-workspace-secondary {
            display: block;
            margin-top: 4px;
            color: #64748B;
            font-size: 12px;
            line-height: 1.5;
        }
        .jobs-workspace-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 10px;
            border-radius: 999px;
            background: #F8FAFC;
            border: 1px solid #E5E7EB;
            color: #334155;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .jobs-workspace-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .jobs-workspace-actionlink {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0 12px;
            border-radius: 12px;
            border: 1px solid #E5E7EB;
            background: #FFFFFF;
            color: #4F46E5;
            font-size: 12px;
            font-weight: 700;
        }
        .jobs-workspace-mobilelist {
            display: none;
            gap: 12px;
            padding: 0 18px 18px;
        }
        .jobs-workspace-mobilecard {
            border: 1px solid #EDF1F8;
            border-radius: 18px;
            background: #FFFFFF;
            padding: 14px;
            display: grid;
            gap: 12px;
        }
        .jobs-workspace-mobilemeta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        .jobs-workspace-mobilemeta-label {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            color: #7C8DB5;
        }
        .jobs-workspace-mobilemeta-value {
            margin-top: 4px;
            font-size: 12px;
            color: #334155;
            line-height: 1.45;
        }
        .jobs-workspace-empty {
            margin: 18px;
            padding: 28px 22px;
            border: 1px dashed #D9E0EF;
            border-radius: 18px;
            background: #FBFCFF;
            text-align: center;
            color: #64748B;
            font-size: 14px;
            line-height: 1.65;
        }
        .jobs-workspace-pagination {
            padding: 0 18px 18px;
        }

        @media (max-width: 1200px) {
            .jobs-workspace-cardrow {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .jobs-workspace-mastergrid {
                grid-template-columns: 1fr;
            }
            .jobs-workspace-topbar {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .jobs-workspace-header,
            .jobs-workspace-searchcard {
                padding: 18px;
            }
            .jobs-workspace-title {
                font-size: 24px;
            }
            .jobs-workspace-cardrow,
            .jobs-workspace-mobilemeta {
                grid-template-columns: 1fr;
            }
            .jobs-workspace-formrow {
                grid-template-columns: 1fr;
            }
            .jobs-workspace-tablewrap {
                display: none;
            }
            .jobs-workspace-mobilelist {
                display: grid;
            }
        }
    </style>

    <div class="jobs-workspace">
        <section class="jobs-workspace-header">
            <div>
                <p class="jobs-workspace-eyebrow">{{ $workspaceMeta['eyebrow'] }}</p>
                <h1 class="jobs-workspace-title">{{ $workspaceMeta['title'] }}</h1>
                <p class="jobs-workspace-subtitle">{{ $workspaceMeta['subtitle'] }}</p>
            </div>

            @if (! empty($toolbarActions))
                <div class="jobs-workspace-toolbar">
                    @foreach ($toolbarActions as $action)
                        <a
                            href="{{ $action['href'] }}"
                            class="jobs-workspace-btn {{ ($action['tone'] ?? 'secondary') === 'primary' ? 'jobs-workspace-btn--primary' : '' }}"
                            @if (! empty($action['new_tab'])) target="_blank" rel="noopener noreferrer" @endif
                        >
                            {{ $action['label'] }}
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($showOrganizationForms)
            @if (session('status'))
                <div class="jobs-workspace-alert">{{ session('status') }}</div>
            @endif

            <section class="jobs-workspace-mastergrid">
                <article id="organization-create" class="jobs-workspace-card jobs-workspace-mastercard">
                    <div class="jobs-workspace-masterhead">
                        <p class="jobs-workspace-mastereyebrow">Create Organization</p>
                        <h2 class="jobs-workspace-mastertitle">Add a new organization</h2>
                        <p class="jobs-workspace-mastercopy">Capture the organization name and mark whether it belongs to the central or state level. State records also need the state name.</p>
                    </div>

                    <form method="POST" action="{{ route('jobs.admin.organizations.store') }}" class="jobs-workspace-masterform" x-data="{ scopeType: @js(old('organization_scope_type', 'central')) }">
                        @csrf
                        <div class="jobs-workspace-field">
                            <label class="jobs-workspace-field__label" for="organization-name">Organization name</label>
                            <input id="organization-name" type="text" name="organization_name" value="{{ old('organization_name') }}" class="jobs-workspace-field__input" placeholder="Haryana Staff Selection Commission">
                            @error('organization_name') <p class="jobs-workspace-field__error">{{ $message }}</p> @enderror
                        </div>

                        <div class="jobs-workspace-formrow">
                            <div class="jobs-workspace-field">
                                <label class="jobs-workspace-field__label" for="organization-scope">Type</label>
                                <select id="organization-scope" name="organization_scope_type" class="jobs-workspace-field__select" x-model="scopeType">
                                    <option value="central" @selected(old('organization_scope_type', 'central') === 'central')>Central</option>
                                    <option value="state" @selected(old('organization_scope_type') === 'state')>State</option>
                                </select>
                                <p class="jobs-workspace-field__hint">Select central for pan-India bodies, or state for state-specific organizations.</p>
                                @error('organization_scope_type') <p class="jobs-workspace-field__error">{{ $message }}</p> @enderror
                            </div>

                            <div class="jobs-workspace-field" x-cloak x-show="scopeType === 'state'">
                                <label class="jobs-workspace-field__label" for="organization-state">State name</label>
                                <input id="organization-state" type="text" name="organization_state_name" value="{{ old('organization_state_name') }}" class="jobs-workspace-field__input" placeholder="Haryana">
                                <p class="jobs-workspace-field__hint">Required only when the organization type is state.</p>
                                @error('organization_state_name') <p class="jobs-workspace-field__error">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <button type="submit" class="jobs-workspace-btn jobs-workspace-btn--primary jobs-workspace-btn--full">Save Organization</button>
                    </form>
                </article>

                <article id="department-create" class="jobs-workspace-card jobs-workspace-mastercard">
                    <div class="jobs-workspace-masterhead">
                        <p class="jobs-workspace-mastereyebrow">Create Department</p>
                        <h2 class="jobs-workspace-mastertitle">Add a new department</h2>
                        <p class="jobs-workspace-mastercopy">Use the same fields for departments so you can classify them by central or state level without mixing them into recruitment records.</p>
                    </div>

                    <form method="POST" action="{{ route('jobs.admin.departments.store') }}" class="jobs-workspace-masterform" x-data="{ scopeType: @js(old('department_scope_type', 'central')) }">
                        @csrf
                        <div class="jobs-workspace-field">
                            <label class="jobs-workspace-field__label" for="department-name">Department name</label>
                            <input id="department-name" type="text" name="department_name" value="{{ old('department_name') }}" class="jobs-workspace-field__input" placeholder="Recruitment Department">
                            @error('department_name') <p class="jobs-workspace-field__error">{{ $message }}</p> @enderror
                        </div>

                        <div class="jobs-workspace-formrow">
                            <div class="jobs-workspace-field">
                                <label class="jobs-workspace-field__label" for="department-scope">Type</label>
                                <select id="department-scope" name="department_scope_type" class="jobs-workspace-field__select" x-model="scopeType">
                                    <option value="central" @selected(old('department_scope_type', 'central') === 'central')>Central</option>
                                    <option value="state" @selected(old('department_scope_type') === 'state')>State</option>
                                </select>
                                <p class="jobs-workspace-field__hint">Select central for nationwide departments, or state for state-specific departments.</p>
                                @error('department_scope_type') <p class="jobs-workspace-field__error">{{ $message }}</p> @enderror
                            </div>

                            <div class="jobs-workspace-field" x-cloak x-show="scopeType === 'state'">
                                <label class="jobs-workspace-field__label" for="department-state">State name</label>
                                <input id="department-state" type="text" name="department_state_name" value="{{ old('department_state_name') }}" class="jobs-workspace-field__input" placeholder="Haryana">
                                <p class="jobs-workspace-field__hint">Required only when the department type is state.</p>
                                @error('department_state_name') <p class="jobs-workspace-field__error">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <button type="submit" class="jobs-workspace-btn jobs-workspace-btn--primary jobs-workspace-btn--full">Save Department</button>
                    </form>
                </article>
            </section>
        @endif

        <section class="jobs-workspace-topbar">
            <div class="jobs-workspace-card jobs-workspace-searchcard">
                <form method="GET" action="{{ request()->url() }}" class="jobs-workspace-searchform">
                    <input
                        type="text"
                        name="search"
                        value="{{ $filters['search'] }}"
                        class="jobs-workspace-searchinput"
                        placeholder="Search this workspace"
                    >
                    <button type="submit" class="jobs-workspace-btn jobs-workspace-btn--primary">Search</button>
                    @if ($filters['search'] !== '')
                        <a href="{{ request()->url() }}" class="jobs-workspace-btn">Reset</a>
                    @endif
                </form>
            </div>
        </section>

        @if (! empty($summaryCards))
            <section class="jobs-workspace-cardrow">
                @foreach ($summaryCards as $card)
                    @php($colors = $toneColors[$card['tone'] ?? 'gray'] ?? $toneColors['gray'])
                    <article class="jobs-workspace-card jobs-workspace-stat">
                        <p class="jobs-workspace-stat__label">{{ $card['label'] }}</p>
                        <span class="jobs-workspace-stat__value" style="background: {{ $colors['bg'] }}; color: {{ $colors['text'] }};">
                            {{ $card['value'] }}
                        </span>
                    </article>
                @endforeach
            </section>
        @endif

        <section class="jobs-workspace-tablecard">
            <div class="jobs-workspace-tablehead">
                <h2 class="jobs-workspace-tabletitle">{{ $workspaceMeta['title'] }} Workspace</h2>
                <p class="jobs-workspace-tablemeta">
                    @if ($hasRows)
                        Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ $rows->total() }} rows
                    @else
                        {{ $emptyState }}
                    @endif
                </p>
            </div>

            @if ($hasRows)
                <div class="jobs-workspace-tablewrap">
                    <table class="jobs-workspace-table">
                        <thead>
                            <tr>
                                @foreach ($columns as $column)
                                    <th>{{ $column['label'] }}</th>
                                @endforeach
                                @if ($hasActions)
                                    <th>Actions</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    @foreach ($columns as $column)
                                        <?php
                                            $value = data_get($row, $column['key']);
                                            $isPrimary = $column === $columns[0];
                                            $secondaryText = null;

                                            if ($isPrimary) {
                                                if (filled(data_get($row, 'description'))) {
                                                    $secondaryText = data_get($row, 'description');
                                                } elseif (filled(data_get($row, 'organization')) && $column['key'] === 'title') {
                                                    $secondaryText = data_get($row, 'organization');
                                                } elseif (filled(data_get($row, 'count_label')) && $column['key'] === 'count_value') {
                                                    $secondaryText = data_get($row, 'count_label');
                                                }
                                            }
                                        ?>
                                        <td>
                                            @if ($isPrimary)
                                                <span class="jobs-workspace-primary">{{ $value }}</span>
                                                @if (filled($secondaryText))
                                                    <span class="jobs-workspace-secondary">{{ $secondaryText }}</span>
                                                @endif
                                            @elseif (in_array($column['key'], $pillKeys, true))
                                                <span class="jobs-workspace-pill">{{ $value }}</span>
                                            @elseif ($column['key'] === 'slug' && filled(data_get($row, 'preview')))
                                                <span class="jobs-workspace-primary">{{ $value }}</span>
                                                <span class="jobs-workspace-secondary">{{ data_get($row, 'preview') }}</span>
                                            @else
                                                {{ $value }}
                                            @endif
                                        </td>
                                    @endforeach
                                    @if ($hasActions)
                                        <td>
                                            <div class="jobs-workspace-actions">
                                                @foreach ((array) data_get($row, 'actions', []) as $action)
                                                    <a
                                                        href="{{ $action['href'] }}"
                                                        class="jobs-workspace-actionlink"
                                                        @if (! empty($action['new_tab'])) target="_blank" rel="noopener noreferrer" @endif
                                                    >
                                                        {{ $action['label'] }}
                                                    </a>
                                                @endforeach
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="jobs-workspace-mobilelist">
                    @foreach ($rows as $row)
                        <article class="jobs-workspace-mobilecard">
                            <?php
                                $mobileSecondaryText = null;

                                if (filled(data_get($row, 'organization')) && $columns[0]['key'] === 'title') {
                                    $mobileSecondaryText = data_get($row, 'organization');
                                } elseif (filled(data_get($row, 'description'))) {
                                    $mobileSecondaryText = data_get($row, 'description');
                                }
                            ?>
                            <div>
                                <div class="jobs-workspace-primary">{{ data_get($row, $columns[0]['key']) }}</div>
                                @if (filled($mobileSecondaryText))
                                    <span class="jobs-workspace-secondary">{{ $mobileSecondaryText }}</span>
                                @endif
                            </div>

                            <div class="jobs-workspace-mobilemeta">
                                @foreach (collect($columns)->slice(1) as $column)
                                    <div>
                                        <div class="jobs-workspace-mobilemeta-label">{{ $column['label'] }}</div>
                                        <div class="jobs-workspace-mobilemeta-value">
                                            @if (in_array($column['key'], $pillKeys, true))
                                                <span class="jobs-workspace-pill">{{ data_get($row, $column['key']) }}</span>
                                            @else
                                                {{ data_get($row, $column['key']) }}
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            @if ($hasActions && ! empty(data_get($row, 'actions')))
                                <div class="jobs-workspace-actions">
                                    @foreach ((array) data_get($row, 'actions', []) as $action)
                                        <a
                                            href="{{ $action['href'] }}"
                                            class="jobs-workspace-actionlink"
                                            @if (! empty($action['new_tab'])) target="_blank" rel="noopener noreferrer" @endif
                                        >
                                            {{ $action['label'] }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>

                @if ($rows->hasPages())
                    <div class="jobs-workspace-pagination">
                        {{ $rows->links() }}
                    </div>
                @endif
            @else
                <div class="jobs-workspace-empty">{{ $emptyState }}</div>
            @endif
        </section>
    </div>
</x-layouts.jobs-admin>
