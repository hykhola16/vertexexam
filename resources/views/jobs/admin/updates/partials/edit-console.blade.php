@php
    $editTabs = [
        ['key' => 'overview', 'label' => 'Overview'],
        ['key' => 'vacancy-details', 'label' => 'Vacancy Details'],
        ['key' => 'important-dates', 'label' => 'Important Dates'],
        ['key' => 'admit-cards', 'label' => 'Admit Cards'],
        ['key' => 'answer-keys', 'label' => 'Answer Keys'],
        ['key' => 'results-cutoff', 'label' => 'Results & Cut-off'],
        ['key' => 'important-links', 'label' => 'Important Links'],
        ['key' => 'seo-social', 'label' => 'SEO & Social'],
        ['key' => 'history-revisions', 'label' => 'History & Revisions'],
    ];
@endphp

<div class="jobs-create-layout">
    <div class="jobs-create-main">
        @if (session('status'))
            <div class="jobs-create-card jobs-create-section" style="border-color:#DCCFFF;background:#FBF8FF;color:#5B21B6;font-size:12px;font-weight:600;">
                {{ session('status') }}
            </div>
        @endif

        <section class="jobs-create-card jobs-create-section">
            <div class="jobs-create-sectionhead" style="margin-bottom:12px;">
                <div class="jobs-create-sectionicon">{!! $icon('layers') !!}</div>
                <div>
                    <h2 class="jobs-create-sectiontitle">Recruitment Lifecycle Console</h2>
                    <p class="jobs-create-sectionhelp">Manage one recruitment parent and all lifecycle child stages from dedicated tabs.</p>
                </div>
            </div>

            <div class="jobs-create-summarygrid">
                <div class="jobs-create-summaryitem">
                    <p class="jobs-create-summarylabel">Public ID</p>
                    <p class="jobs-create-summaryvalue">{{ $recruitment->public_id }}</p>
                    <p class="jobs-create-summarymeta">Slug: {{ $recruitment->slug }}</p>
                </div>
                <div class="jobs-create-summaryitem">
                    <p class="jobs-create-summarylabel">Current Stage</p>
                    <p class="jobs-create-summaryvalue">{{ \App\Support\Jobs\RecruitmentLifecycleOptions::updateTypeLabel($recruitment->current_stage ?? 'job_vacancy') }}</p>
                    <p class="jobs-create-summarymeta">Overall: {{ $recruitment->overall_status ?: 'Draft' }}</p>
                </div>
                <div class="jobs-create-summaryitem">
                    <p class="jobs-create-summarylabel">Publish & Verify</p>
                    <p class="jobs-create-summaryvalue">{{ $recruitment->publish_status }}</p>
                    <p class="jobs-create-summarymeta">Verification: {{ $recruitment->verification_status }}</p>
                </div>
            </div>

            <div class="jobs-create-tabs" style="margin-top:14px;">
                @foreach ($editTabs as $tab)
                    <button type="button" class="jobs-create-tab" :class="activeTab === '{{ $tab['key'] }}' ? 'jobs-create-tab--active' : ''" @click="setTab('{{ $tab['key'] }}')">{{ $tab['label'] }}</button>
                @endforeach
            </div>
        </section>

        <form id="jobs-parent-form" method="POST" action="{{ route('jobs.admin.update', $recruitment) }}" enctype="multipart/form-data" @submit="handleSubmit" @input="markDirty" @change="markDirty">
            @csrf
            @method('PUT')
            <input type="hidden" name="workflow_mode" value="existing_lifecycle">
            <input type="hidden" name="recruitment_id" value="{{ $recruitment->id }}">
            <input type="hidden" name="intent" value="draft">

            <div x-show="activeTab === 'overview'" x-cloak class="jobs-create-main" style="gap:16px;">
                <section class="jobs-create-card jobs-create-section">
                    @include('jobs.admin.updates.partials.section-heading', [
                        'iconName' => 'badge-check',
                        'title' => 'Overview Status',
                        'help' => 'Edit parent-level stage and visibility metadata without changing child stage history.',
                    ])
                    <div class="jobs-create-formgrid-4">
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Current Stage</label>
                            <select name="update_type" class="jobs-create-select">
                                @foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::UPDATE_TYPES as $lifecycleType)
                                    <option value="{{ $lifecycleType }}" @selected(old('update_type', $recruitment->current_stage ?? 'job_vacancy') === $lifecycleType)>{{ \App\Support\Jobs\RecruitmentLifecycleOptions::updateTypeLabel($lifecycleType) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Recruitment Year</label>
                            <input type="number" name="recruitment_year" class="jobs-create-input" value="{{ old('recruitment_year', data_get($fieldDefaults, 'recruitment_year')) }}">
                        </div>
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Last Public Update</label>
                            <input type="text" class="jobs-create-input" value="{{ optional($recruitment->latest_public_update_at)->format('d M Y h:i A') ?: 'Not published yet' }}" readonly>
                        </div>
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Last Updated</label>
                            <input type="text" class="jobs-create-input" value="{{ optional($recruitment->updated_at)->format('d M Y h:i A') }}" readonly>
                        </div>
                    </div>
                </section>

                @include('jobs.admin.updates.partials.basic-information')
                @include('jobs.admin.updates.partials.location-classification')
            </div>

            <div x-show="activeTab === 'vacancy-details'" x-cloak>
                @include('jobs.admin.updates.partials.job-vacancy-fields')
            </div>

            <div x-show="activeTab === 'seo-social'" x-cloak>
                @include('jobs.admin.updates.partials.seo-social')
            </div>
        </form>

        <section x-show="activeTab === 'important-dates'" x-cloak class="jobs-create-card jobs-create-section">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'calendar-days',
                'title' => 'Important Dates',
                'help' => 'Add, update and review persisted lifecycle dates without shrinking them into a cramped table.',
            ])

            <form method="POST" action="{{ route('jobs.admin.dates.store', $recruitment) }}" class="jobs-create-repeatcard">
                @csrf
                <div class="jobs-create-formgrid-4">
                    <div class="jobs-create-field">
                        <label class="jobs-create-label">Event Type</label>
                        <select name="event_type" class="jobs-create-select">
                            @foreach ($formOptions['vacancyDateStatuses'] ? \App\Support\Jobs\RecruitmentLifecycleOptions::DATE_EVENT_TYPES : [] as $eventType)
                                <option value="{{ $eventType }}">{{ $eventType }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Custom Label</label><input type="text" name="custom_label" class="jobs-create-input" placeholder="Optional custom label"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Starts At</label><input type="date" name="start_at" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Ends At</label><input type="date" name="end_at" class="jobs-create-input"></div>
                    <div class="jobs-create-field">
                        <label class="jobs-create-label">Date Status</label>
                        <select name="date_status" class="jobs-create-select">
                            @foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::DATE_STATUSES as $dateStatus)
                                <option value="{{ $dateStatus }}">{{ ucwords(str_replace('_', ' ', $dateStatus)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Official URL</label><input type="url" name="official_link" class="jobs-create-input" placeholder="https://"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Sort Order</label><input type="number" name="sort_order" class="jobs-create-input" value="{{ ($recruitment->dates->max('sort_order') ?? 0) + 1 }}"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Public</label><select name="is_public" class="jobs-create-select"><option value="1">Yes</option><option value="0">No</option></select></div>
                </div>
                <div class="jobs-create-field" style="margin-top:12px;"><label class="jobs-create-label">Notes</label><textarea name="notes" class="jobs-create-textarea" style="min-height:84px;"></textarea></div>
                <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-addbtn jobs-create-addbtn--wide">{!! $icon('plus') !!}<span>Add Important Date</span></button></div>
            </form>

            <div class="jobs-create-repeater" style="margin-top:14px;">
                @forelse ($recruitment->dates->sortBy('sort_order') as $dateRow)
                    <div class="jobs-create-repeatcard">
                        <div class="jobs-create-repeathead">
                            <p class="jobs-create-repeattitle">{{ $dateRow->custom_label ?: $dateRow->event_type }}</p>
                            <form method="POST" action="{{ route('jobs.admin.dates.destroy', [$recruitment, $dateRow]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="jobs-create-dangerbtn">{!! $icon('trash') !!}<span>Delete</span></button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('jobs.admin.dates.update', [$recruitment, $dateRow]) }}">
                            @csrf
                            @method('PUT')
                            <div class="jobs-create-formgrid-4">
                                <div class="jobs-create-field"><label class="jobs-create-label">Event Type</label><input type="text" name="event_type" class="jobs-create-input" value="{{ $dateRow->event_type }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Custom Label</label><input type="text" name="custom_label" class="jobs-create-input" value="{{ $dateRow->custom_label }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Starts At</label><input type="date" name="start_at" class="jobs-create-input" value="{{ optional($dateRow->start_at)->toDateString() }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Ends At</label><input type="date" name="end_at" class="jobs-create-input" value="{{ optional($dateRow->end_at)->toDateString() }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Date Status</label><input type="text" name="date_status" class="jobs-create-input" value="{{ $dateRow->date_status }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Official URL</label><input type="url" name="official_link" class="jobs-create-input" value="{{ $dateRow->official_link }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Sort Order</label><input type="number" name="sort_order" class="jobs-create-input" value="{{ $dateRow->sort_order }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Public</label><select name="is_public" class="jobs-create-select"><option value="1" @selected($dateRow->is_public)>Yes</option><option value="0" @selected(! $dateRow->is_public)>No</option></select></div>
                            </div>
                            <div class="jobs-create-field" style="margin-top:12px;"><label class="jobs-create-label">Notes</label><textarea name="notes" class="jobs-create-textarea" style="min-height:84px;">{{ $dateRow->notes }}</textarea></div>
                            <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-inlinebtn">{!! $icon('save') !!}<span>Update Date</span></button></div>
                        </form>
                    </div>
                @empty
                    <div class="jobs-create-warning">No important dates saved yet.</div>
                @endforelse
            </div>
        </section>

        <section x-show="activeTab === 'admit-cards'" x-cloak class="jobs-create-card jobs-create-section">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'badge-id-card',
                'title' => 'Admit Cards',
                'help' => 'Support multiple admit-card releases with real publish status and verification controls.',
            ])

            <form method="POST" action="{{ route('jobs.admin.admit-cards.store', $recruitment) }}" class="jobs-create-repeatcard">
                @csrf
                <div class="jobs-create-formgrid-4">
                    <div class="jobs-create-field"><label class="jobs-create-label">Title</label><input type="text" name="title" class="jobs-create-input" placeholder="SSC CGL Tier 1 Admit Card"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Stage Name</label><input type="text" name="stage_name" class="jobs-create-input" value="{{ $recruitment->exam_name }}"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Release Date</label><input type="date" name="release_date" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Exam Date</label><input type="date" name="exam_date" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Shift</label><input type="text" name="shift_name" class="jobs-create-input" placeholder="Shift 1"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Region</label><input type="text" name="region" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Admit Card URL</label><input type="url" name="admit_card_url" class="jobs-create-input" placeholder="https://"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Exam City URL</label><input type="url" name="exam_city_url" class="jobs-create-input" placeholder="https://"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Verification</label><select name="verification_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::VERIFICATION_STATUSES as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Publish Status</label><select name="publish_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::PUBLISH_STATUSES as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Public</label><select name="is_public" class="jobs-create-select"><option value="1">Yes</option><option value="0">No</option></select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Official Source URL</label><input type="url" name="official_source_url" class="jobs-create-input" placeholder="https://"></div>
                </div>
                <div class="jobs-create-formgrid-2" style="margin-top:12px;">
                    <div class="jobs-create-field"><label class="jobs-create-label">Required Documents</label><textarea name="required_documents" class="jobs-create-textarea" style="min-height:90px;"></textarea></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Instructions</label><textarea name="exam_day_instructions" class="jobs-create-textarea" style="min-height:90px;"></textarea></div>
                </div>
                <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-addbtn jobs-create-addbtn--wide">{!! $icon('plus') !!}<span>Add Admit Card</span></button></div>
            </form>

            <div class="jobs-create-repeater" style="margin-top:14px;">
                @forelse ($recruitment->admitCards->sortBy('sort_order') as $admitCard)
                    <div class="jobs-create-repeatcard">
                        <div class="jobs-create-repeathead">
                            <p class="jobs-create-repeattitle">{{ $admitCard->title }}</p>
                            <form method="POST" action="{{ route('jobs.admin.admit-cards.destroy', [$recruitment, $admitCard]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="jobs-create-dangerbtn">{!! $icon('trash') !!}<span>Delete</span></button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('jobs.admin.admit-cards.update', [$recruitment, $admitCard]) }}">
                            @csrf
                            @method('PUT')
                            <div class="jobs-create-formgrid-4">
                                <div class="jobs-create-field"><label class="jobs-create-label">Title</label><input type="text" name="title" class="jobs-create-input" value="{{ $admitCard->title }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Stage Name</label><input type="text" name="stage_name" class="jobs-create-input" value="{{ $admitCard->stage_name }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Release Date</label><input type="date" name="release_date" class="jobs-create-input" value="{{ optional($admitCard->release_date)->toDateString() }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Exam Date</label><input type="date" name="exam_date" class="jobs-create-input" value="{{ optional($admitCard->exam_date)->toDateString() }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Shift</label><input type="text" name="shift_name" class="jobs-create-input" value="{{ $admitCard->shift_name }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Region</label><input type="text" name="region" class="jobs-create-input" value="{{ $admitCard->region }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Admit Card URL</label><input type="url" name="admit_card_url" class="jobs-create-input" value="{{ $admitCard->admit_card_url }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Verification</label><select name="verification_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::VERIFICATION_STATUSES as $status)<option value="{{ $status }}" @selected($admitCard->verification_status === $status)>{{ $status }}</option>@endforeach</select></div>
                            </div>
                            <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-inlinebtn">{!! $icon('save') !!}<span>Update Admit Card</span></button></div>
                        </form>
                    </div>
                @empty
                    <div class="jobs-create-warning">No admit cards saved yet.</div>
                @endforelse
            </div>
        </section>

        <section x-show="activeTab === 'answer-keys'" x-cloak class="jobs-create-card jobs-create-section">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'key-round',
                'title' => 'Answer Keys',
                'help' => 'Handle multiple releases and multiple shift/paper rows with duplicate protection.',
            ])

            <form method="POST" action="{{ route('jobs.admin.answer-key-releases.store', $recruitment) }}" class="jobs-create-repeatcard">
                @csrf
                <div class="jobs-create-formgrid-4">
                    <div class="jobs-create-field"><label class="jobs-create-label">Release Type</label><select name="release_type" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::ANSWER_KEY_RELEASE_TYPES as $releaseType)<option value="{{ $releaseType }}">{{ $releaseType }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Release Title</label><input type="text" name="release_title" class="jobs-create-input" placeholder="Provisional Answer Key"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Release Date</label><input type="date" name="release_date" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Publish Status</label><select name="publish_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::PUBLISH_STATUSES as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Official Notice URL</label><input type="url" name="official_notice_url" class="jobs-create-input" placeholder="https://"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Answer Key URL</label><input type="url" name="general_answer_key_url" class="jobs-create-input" placeholder="https://"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Response Sheet URL</label><input type="url" name="response_sheet_url" class="jobs-create-input" placeholder="https://"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Verification</label><select name="verification_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::VERIFICATION_STATUSES as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></div>
                </div>
                <div class="jobs-create-formgrid-4" style="margin-top:12px;">
                    <div class="jobs-create-field"><label class="jobs-create-label">Objection Allowed</label><select name="objection_allowed" class="jobs-create-select"><option value="1">Yes</option><option value="0">No</option></select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Objection Start</label><input type="date" name="objection_start_at" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Objection End</label><input type="date" name="objection_end_at" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Objection Fee</label><input type="text" name="objection_fee" class="jobs-create-input"></div>
                </div>
                <div class="jobs-create-field" style="margin-top:12px;"><label class="jobs-create-label">Instructions</label><textarea name="instructions" class="jobs-create-textarea" style="min-height:84px;"></textarea></div>

                <div class="jobs-create-summarybar" style="margin-top:14px;">
                    <span>Shift / Paper Rows</span>
                    <button type="button" class="jobs-create-inlinebtn" @click="copyReleaseFieldToAll('exam_date', releaseDraftItems[0]?.exam_date || '')">Copy Exam Date To All</button>
                    <button type="button" class="jobs-create-inlinebtn" @click="copyReleaseFieldToAll('paper_name', releaseDraftItems[0]?.paper_name || '')">Copy Paper Name To All</button>
                </div>

                <div class="jobs-create-repeater" style="margin-top:12px;">
                    <template x-for="(item, index) in releaseDraftItems" :key="'draft-item-' + index">
                        <div class="jobs-create-repeatcard">
                            <div class="jobs-create-repeathead">
                                <p class="jobs-create-repeattitle">Shift / Paper Row <span x-text="index + 1"></span></p>
                                <div class="jobs-create-inlineactions">
                                    <button type="button" class="jobs-create-inlinebtn" @click="duplicateReleaseDraftItem(index)">{!! $icon('copy') !!}<span>Duplicate</span></button>
                                    <button type="button" class="jobs-create-dangerbtn" @click="removeReleaseDraftItem(index)">{!! $icon('trash') !!}<span>Delete</span></button>
                                </div>
                            </div>
                            <div class="jobs-create-formgrid-4">
                                <div class="jobs-create-field"><label class="jobs-create-label">Exam Date</label><input type="date" class="jobs-create-input" :name="'items[' + index + '][exam_date]'" x-model="item.exam_date"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Shift</label><input type="text" class="jobs-create-input" :name="'items[' + index + '][shift_name]'" x-model="item.shift_name"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Session</label><input type="text" class="jobs-create-input" :name="'items[' + index + '][session_label]'" x-model="item.session_label"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Paper Name</label><input type="text" class="jobs-create-input" :name="'items[' + index + '][paper_name]'" x-model="item.paper_name"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Subject</label><input type="text" class="jobs-create-input" :name="'items[' + index + '][subject_name]'" x-model="item.subject_name"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Post Name</label><input type="text" class="jobs-create-input" :name="'items[' + index + '][post_name]'" x-model="item.post_name"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Set / Series</label><input type="text" class="jobs-create-input" :name="'items[' + index + '][set_series]'" x-model="item.set_series"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Language</label><input type="text" class="jobs-create-input" :name="'items[' + index + '][language]'" x-model="item.language"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Answer Key URL</label><input type="url" class="jobs-create-input" :name="'items[' + index + '][answer_key_url]'" x-model="item.answer_key_url"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Response Sheet URL</label><input type="url" class="jobs-create-input" :name="'items[' + index + '][response_sheet_url]'" x-model="item.response_sheet_url"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Question Paper URL</label><input type="url" class="jobs-create-input" :name="'items[' + index + '][question_paper_url]'" x-model="item.question_paper_url"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Objection URL</label><input type="url" class="jobs-create-input" :name="'items[' + index + '][objection_url]'" x-model="item.objection_url"></div>
                                <div class="jobs-create-field">
                                    <label class="jobs-create-label">Published</label>
                                    <select class="jobs-create-select" :name="'items[' + index + '][is_published]'" x-model="item.is_published">
                                        <option value="1">Yes</option>
                                        <option value="0">No</option>
                                    </select>
                                </div>
                            </div>
                            <div class="jobs-create-field" style="margin-top:12px;"><label class="jobs-create-label">Notes</label><textarea class="jobs-create-textarea" style="min-height:80px;" :name="'items[' + index + '][notes]'" x-model="item.notes"></textarea></div>
                        </div>
                    </template>
                    <button type="button" class="jobs-create-addbtn" @click="addReleaseDraftItem()">{!! $icon('plus') !!}<span>Add Shift / Paper Row</span></button>
                </div>

                <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-addbtn jobs-create-addbtn--wide">{!! $icon('plus') !!}<span>Add Answer Key Release</span></button></div>
            </form>

            <div class="jobs-create-repeater" style="margin-top:14px;">
                @forelse ($recruitment->answerKeyReleases->sortBy('sort_order') as $release)
                    <div class="jobs-create-repeatcard">
                        <div class="jobs-create-repeathead">
                            <p class="jobs-create-repeattitle">{{ $release->release_title }} <span class="jobs-create-badge" style="background:#F8F3FF;color:#7C3AED;margin-left:8px;">{{ $release->release_type }}</span></p>
                            <form method="POST" action="{{ route('jobs.admin.answer-key-releases.destroy', [$recruitment, $release]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="jobs-create-dangerbtn">{!! $icon('trash') !!}<span>Delete Release</span></button>
                            </form>
                        </div>

                        <form method="POST" action="{{ route('jobs.admin.answer-key-releases.update', [$recruitment, $release]) }}">
                            @csrf
                            @method('PUT')
                            <div class="jobs-create-formgrid-4">
                                <div class="jobs-create-field"><label class="jobs-create-label">Release Type</label><input type="text" name="release_type" class="jobs-create-input" value="{{ $release->release_type }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Release Title</label><input type="text" name="release_title" class="jobs-create-input" value="{{ $release->release_title }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Release Date</label><input type="date" name="release_date" class="jobs-create-input" value="{{ optional($release->release_date)->toDateString() }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Publish Status</label><select name="publish_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::PUBLISH_STATUSES as $status)<option value="{{ $status }}" @selected($release->publish_status === $status)>{{ $status }}</option>@endforeach</select></div>
                            </div>
                            <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-inlinebtn">{!! $icon('save') !!}<span>Update Release</span></button></div>
                        </form>

                        <div class="jobs-create-repeater" style="margin-top:12px;">
                            @foreach ($release->items->sortBy('sort_order') as $item)
                                <div class="jobs-create-repeatcard" style="background:#FFFFFF;">
                                    <div class="jobs-create-repeathead">
                                        <p class="jobs-create-repeattitle">{{ $item->paper_name ?: 'Shift Row' }} @if($item->shift_name)<span class="jobs-create-summarymeta">• {{ $item->shift_name }}</span>@endif</p>
                                        <form method="POST" action="{{ route('jobs.admin.answer-key-releases.items.destroy', [$recruitment, $release, $item]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="jobs-create-dangerbtn">{!! $icon('trash') !!}<span>Delete Row</span></button>
                                        </form>
                                    </div>
                                    <form method="POST" action="{{ route('jobs.admin.answer-key-releases.items.update', [$recruitment, $release, $item]) }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="jobs-create-formgrid-4">
                                            <div class="jobs-create-field"><label class="jobs-create-label">Exam Date</label><input type="date" name="exam_date" class="jobs-create-input" value="{{ optional($item->exam_date)->toDateString() }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Shift</label><input type="text" name="shift_name" class="jobs-create-input" value="{{ $item->shift_name }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Paper Name</label><input type="text" name="paper_name" class="jobs-create-input" value="{{ $item->paper_name }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Language</label><input type="text" name="language" class="jobs-create-input" value="{{ $item->language }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Set / Series</label><input type="text" name="set_series" class="jobs-create-input" value="{{ $item->set_series }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Answer Key URL</label><input type="url" name="answer_key_url" class="jobs-create-input" value="{{ $item->answer_key_url }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Response Sheet URL</label><input type="url" name="response_sheet_url" class="jobs-create-input" value="{{ $item->response_sheet_url }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Question Paper URL</label><input type="url" name="question_paper_url" class="jobs-create-input" value="{{ $item->question_paper_url }}"></div>
                                            <div class="jobs-create-field"><label class="jobs-create-label">Published</label><select name="is_published" class="jobs-create-select"><option value="1" @selected($item->is_published)>Yes</option><option value="0" @selected(! $item->is_published)>No</option></select></div>
                                        </div>
                                        <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-inlinebtn">{!! $icon('save') !!}<span>Update Row</span></button></div>
                                    </form>
                                </div>
                            @endforeach

                            <form method="POST" action="{{ route('jobs.admin.answer-key-releases.items.store', [$recruitment, $release]) }}" class="jobs-create-repeatcard" style="background:#FFFFFF;">
                                @csrf
                                <div class="jobs-create-formgrid-4">
                                    <div class="jobs-create-field"><label class="jobs-create-label">New Row Date</label><input type="date" name="exam_date" class="jobs-create-input"></div>
                                    <div class="jobs-create-field"><label class="jobs-create-label">Shift</label><input type="text" name="shift_name" class="jobs-create-input"></div>
                                    <div class="jobs-create-field"><label class="jobs-create-label">Paper Name</label><input type="text" name="paper_name" class="jobs-create-input"></div>
                                    <div class="jobs-create-field"><label class="jobs-create-label">Language</label><input type="text" name="language" class="jobs-create-input" value="English"></div>
                                    <div class="jobs-create-field"><label class="jobs-create-label">Set / Series</label><input type="text" name="set_series" class="jobs-create-input"></div>
                                    <div class="jobs-create-field"><label class="jobs-create-label">Answer Key URL</label><input type="url" name="answer_key_url" class="jobs-create-input"></div>
                                    <div class="jobs-create-field"><label class="jobs-create-label">Published</label><select name="is_published" class="jobs-create-select"><option value="1" selected>Yes</option><option value="0">No</option></select></div>
                                </div>
                                <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-addbtn">{!! $icon('plus') !!}<span>Add Shift Row</span></button></div>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="jobs-create-warning">No answer-key releases saved yet.</div>
                @endforelse
            </div>
        </section>

        <section x-show="activeTab === 'results-cutoff'" x-cloak class="jobs-create-card jobs-create-section">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'trophy',
                'title' => 'Results & Cut-off',
                'help' => 'Store multiple result records, scorecards, cut-offs and merit-list links under one recruitment.',
            ])

            <form method="POST" action="{{ route('jobs.admin.results.store', $recruitment) }}" class="jobs-create-repeatcard">
                @csrf
                <div class="jobs-create-formgrid-4">
                    <div class="jobs-create-field"><label class="jobs-create-label">Result Type</label><select name="result_type" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::RESULT_TYPES as $resultType)<option value="{{ $resultType }}">{{ $resultType }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Title</label><input type="text" name="title" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Stage Name</label><input type="text" name="stage_name" class="jobs-create-input" value="{{ $recruitment->exam_name }}"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Release Date</label><input type="date" name="release_date" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Result URL</label><input type="url" name="result_url" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Scorecard URL</label><input type="url" name="scorecard_url" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Cut-off URL</label><input type="url" name="cutoff_url" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Merit List URL</label><input type="url" name="merit_list_url" class="jobs-create-input"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Verification</label><select name="verification_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::VERIFICATION_STATUSES as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Publish Status</label><select name="publish_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::PUBLISH_STATUSES as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Public</label><select name="is_public" class="jobs-create-select"><option value="1">Yes</option><option value="0">No</option></select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Official Source URL</label><input type="url" name="official_source_url" class="jobs-create-input"></div>
                </div>
                <div class="jobs-create-field" style="margin-top:12px;"><label class="jobs-create-label">Instructions</label><textarea name="instructions" class="jobs-create-textarea" style="min-height:84px;"></textarea></div>
                <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-addbtn jobs-create-addbtn--wide">{!! $icon('plus') !!}<span>Add Result Record</span></button></div>
            </form>

            <div class="jobs-create-repeater" style="margin-top:14px;">
                @forelse ($recruitment->results->sortBy('sort_order') as $resultRow)
                    <div class="jobs-create-repeatcard">
                        <div class="jobs-create-repeathead">
                            <p class="jobs-create-repeattitle">{{ $resultRow->title }}</p>
                            <form method="POST" action="{{ route('jobs.admin.results.destroy', [$recruitment, $resultRow]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="jobs-create-dangerbtn">{!! $icon('trash') !!}<span>Delete</span></button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('jobs.admin.results.update', [$recruitment, $resultRow]) }}">
                            @csrf
                            @method('PUT')
                            <div class="jobs-create-formgrid-4">
                                <div class="jobs-create-field"><label class="jobs-create-label">Result Type</label><input type="text" name="result_type" class="jobs-create-input" value="{{ $resultRow->result_type }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Title</label><input type="text" name="title" class="jobs-create-input" value="{{ $resultRow->title }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Release Date</label><input type="date" name="release_date" class="jobs-create-input" value="{{ optional($resultRow->release_date)->toDateString() }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Publish Status</label><select name="publish_status" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::PUBLISH_STATUSES as $status)<option value="{{ $status }}" @selected($resultRow->publish_status === $status)>{{ $status }}</option>@endforeach</select></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Result URL</label><input type="url" name="result_url" class="jobs-create-input" value="{{ $resultRow->result_url }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Scorecard URL</label><input type="url" name="scorecard_url" class="jobs-create-input" value="{{ $resultRow->scorecard_url }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Cut-off URL</label><input type="url" name="cutoff_url" class="jobs-create-input" value="{{ $resultRow->cutoff_url }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Merit List URL</label><input type="url" name="merit_list_url" class="jobs-create-input" value="{{ $resultRow->merit_list_url }}"></div>
                            </div>
                            <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-inlinebtn">{!! $icon('save') !!}<span>Update Result</span></button></div>
                        </form>
                    </div>
                @empty
                    <div class="jobs-create-warning">No result records saved yet.</div>
                @endforelse
            </div>
        </section>

        <section x-show="activeTab === 'important-links'" x-cloak class="jobs-create-card jobs-create-section">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'external-link',
                'title' => 'Important Links',
                'help' => 'Manage official notification, apply-online, result and support links with explicit primary flags.',
            ])

            <form method="POST" action="{{ route('jobs.admin.links.store', $recruitment) }}" class="jobs-create-repeatcard">
                @csrf
                <div class="jobs-create-links-grid">
                    <div class="jobs-create-field"><label class="jobs-create-label">Label</label><input type="text" name="label" class="jobs-create-input" placeholder="Official Notification"></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Link Type</label><select name="type" class="jobs-create-select">@foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::LINK_TYPES as $linkType)<option value="{{ $linkType }}">{{ $linkType }}</option>@endforeach</select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">URL</label><input type="url" name="url" class="jobs-create-input" placeholder="https://"></div>
                </div>
                <div class="jobs-create-links-grid" style="margin-top:12px;">
                    <div class="jobs-create-field"><label class="jobs-create-label">Open in New Tab</label><select name="open_in_new_tab" class="jobs-create-select"><option value="1">Yes</option><option value="0">No</option></select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Primary</label><select name="is_primary" class="jobs-create-select"><option value="1">Primary</option><option value="0">Secondary</option></select></div>
                    <div class="jobs-create-field"><label class="jobs-create-label">Sort Order</label><input type="number" name="sort_order" class="jobs-create-input" value="{{ ($recruitment->importantLinks->max('sort_order') ?? 0) + 1 }}"></div>
                </div>
                <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-addbtn jobs-create-addbtn--wide">{!! $icon('plus') !!}<span>Add Important Link</span></button></div>
            </form>

            <div class="jobs-create-repeater" style="margin-top:14px;">
                @forelse ($recruitment->importantLinks->sortBy('sort_order') as $link)
                    <div class="jobs-create-repeatcard">
                        <div class="jobs-create-repeathead">
                            <p class="jobs-create-repeattitle">{{ $link->label }}</p>
                            <form method="POST" action="{{ route('jobs.admin.links.destroy', [$recruitment, $link]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="jobs-create-dangerbtn">{!! $icon('trash') !!}<span>Delete</span></button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('jobs.admin.links.update', [$recruitment, $link]) }}">
                            @csrf
                            @method('PUT')
                            <div class="jobs-create-links-grid">
                                <div class="jobs-create-field"><label class="jobs-create-label">Label</label><input type="text" name="label" class="jobs-create-input" value="{{ $link->label }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Type</label><input type="text" name="type" class="jobs-create-input" value="{{ $link->type }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">URL</label><input type="url" name="url" class="jobs-create-input" value="{{ $link->url }}"></div>
                            </div>
                            <div class="jobs-create-links-footer"><button type="submit" class="jobs-create-inlinebtn">{!! $icon('save') !!}<span>Update Link</span></button></div>
                        </form>
                    </div>
                @empty
                    <div class="jobs-create-warning">No important links saved yet.</div>
                @endforelse
            </div>
        </section>

        <section x-show="activeTab === 'history-revisions'" x-cloak class="jobs-create-card jobs-create-section">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'files',
                'title' => 'History & Revisions',
                'help' => 'Review saved recruitment, child-stage and publishing changes from the audit trail.',
            ])

            <div class="jobs-create-repeater">
                @forelse ($recruitment->revisions->sortByDesc('created_at') as $revision)
                    <div class="jobs-create-repeatcard">
                        <div class="jobs-create-formgrid-4">
                            <div class="jobs-create-summaryitem"><p class="jobs-create-summarylabel">Action</p><p class="jobs-create-summaryvalue">{{ \Illuminate\Support\Str::headline($revision->action) }}</p></div>
                            <div class="jobs-create-summaryitem"><p class="jobs-create-summarylabel">Entity</p><p class="jobs-create-summaryvalue">{{ \Illuminate\Support\Str::headline($revision->entity_type ?? 'recruitment_update') }}</p></div>
                            <div class="jobs-create-summaryitem"><p class="jobs-create-summarylabel">Admin</p><p class="jobs-create-summaryvalue">{{ $revision->admin_id ?: $revision->created_by ?: 'System' }}</p></div>
                            <div class="jobs-create-summaryitem"><p class="jobs-create-summarylabel">Date / Time</p><p class="jobs-create-summaryvalue">{{ optional($revision->created_at)->format('d M Y h:i A') }}</p></div>
                        </div>
                        @if ($revision->reason)
                            <div class="jobs-create-warning" style="margin-top:12px;background:#F8FAFC;border-color:#E5EAF5;color:#475569;">Reason: {{ $revision->reason }}</div>
                        @endif
                    </div>
                @empty
                    <div class="jobs-create-warning">No revisions logged yet.</div>
                @endforelse
            </div>
        </section>
    </div>

    <aside class="jobs-create-sidebar">
        <section class="jobs-create-card jobs-create-stickycard">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'send',
                'title' => 'Recruitment Status',
                'help' => 'These fields control parent publish state, verification trace and sidebar save actions.',
            ])
            <div class="jobs-create-field">
                <label class="jobs-create-label">Publish Status</label>
                <select name="status" form="jobs-parent-form" class="jobs-create-select" x-model="publishStatus">
                    @foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::PUBLISH_STATUSES as $publishStatus)
                        <option value="{{ $publishStatus }}" @selected(old('status', data_get($fieldDefaults, 'status', $recruitment->publish_status)) === $publishStatus)>{{ $publishStatus }}</option>
                    @endforeach
                </select>
            </div>
            <div class="jobs-create-formgrid-2">
                <div class="jobs-create-field"><label class="jobs-create-label">Publish Date</label><input type="date" name="publish_date" form="jobs-parent-form" class="jobs-create-input" value="{{ old('publish_date', data_get($fieldDefaults, 'publish_date')) }}"></div>
                <div class="jobs-create-field"><label class="jobs-create-label">Publish Time</label><input type="time" name="publish_time" form="jobs-parent-form" class="jobs-create-input" value="{{ old('publish_time', data_get($fieldDefaults, 'publish_time', '12:00')) }}"></div>
            </div>
            <div class="jobs-create-field">
                <label class="jobs-create-label">Verification Status</label>
                <select name="verification_status" form="jobs-parent-form" class="jobs-create-select">
                    @foreach (\App\Support\Jobs\RecruitmentLifecycleOptions::VERIFICATION_STATUSES as $verificationStatus)
                        <option value="{{ $verificationStatus }}" @selected(old('verification_status', data_get($fieldDefaults, 'verification_status', $recruitment->verification_status)) === $verificationStatus)>{{ $verificationStatus }}</option>
                    @endforeach
                </select>
            </div>
            <div class="jobs-create-field"><label class="jobs-create-label">Official Source URL</label><input type="url" name="official_source_url" form="jobs-parent-form" class="jobs-create-input" value="{{ old('official_source_url', data_get($fieldDefaults, 'official_source_url')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Last Verified Date</label><input type="date" name="verification_last_verified_date" form="jobs-parent-form" class="jobs-create-input" value="{{ old('verification_last_verified_date', data_get($fieldDefaults, 'verification_last_verified_date')) }}"></div>
            <div class="jobs-create-field">
                <label class="jobs-create-label">Verified By</label>
                <select name="verified_by" form="jobs-parent-form" class="jobs-create-select">
                    <option value="">Select admin</option>
                    @foreach ($formOptions['verificationAdmins'] as $verificationAdmin)
                        <option value="{{ $verificationAdmin }}" @selected(old('verified_by', data_get($fieldDefaults, 'verified_by')) === $verificationAdmin)>{{ $verificationAdmin }}</option>
                    @endforeach
                </select>
            </div>
            <div class="jobs-create-field"><label class="jobs-create-label">Source Notes</label><textarea name="source_notes" form="jobs-parent-form" class="jobs-create-textarea" style="min-height:90px;">{{ old('source_notes', data_get($fieldDefaults, 'source_notes')) }}</textarea></div>

            <div class="jobs-create-actionrow">
                <button type="submit" form="jobs-parent-form" onclick="document.querySelector('#jobs-parent-form input[name=intent]').value='draft'" class="jobs-create-action">{!! $icon('save') !!}<span>Save Draft</span></button>
                <button type="submit" form="jobs-parent-form" onclick="document.querySelector('#jobs-parent-form input[name=intent]').value='publish'" class="jobs-create-action jobs-create-action--soft">{!! $icon('eye') !!}<span>Save Changes</span></button>
            </div>
            <a href="{{ route('jobs.admin.create', ['recruitment' => $recruitment->id]) }}" class="jobs-create-action jobs-create-action--primary" style="text-decoration:none;">{!! $icon('plus') !!}<span>Add Lifecycle Update</span></a>
        </section>

        <section class="jobs-create-card jobs-create-stickycard">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'badge-check',
                'title' => 'Lifecycle Completeness',
                'help' => 'DB-driven timeline state keeps this sidebar honest.',
            ])
            <div class="jobs-create-quality">
                @foreach ($timeline as $timelineNode)
                    <div class="jobs-create-qualityrow {{ in_array($timelineNode['status'], ['Completed', 'Current'], true) ? 'jobs-create-qualityrow--ok' : 'jobs-create-qualityrow--warn' }}">
                        {!! $icon($timelineNode['status'] === 'Current' ? 'check-circle' : 'circle') !!}
                        <span>{{ $timelineNode['label'] }}: {{ $timelineNode['status'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="jobs-create-card jobs-create-stickycard">
            @include('jobs.admin.updates.partials.section-heading', [
                'iconName' => 'files',
                'title' => 'Revision Summary',
                'help' => 'Quick audit context from the latest logged records.',
            ])
            <div class="jobs-create-summaryitem">
                <p class="jobs-create-summarylabel">Revision Count</p>
                <p class="jobs-create-summaryvalue">{{ $recruitment->revisions->count() }}</p>
                <p class="jobs-create-summarymeta">Latest edit: {{ optional($recruitment->revisions->sortByDesc('created_at')->first()?->created_at)->format('d M Y h:i A') ?: 'Not available' }}</p>
            </div>
        </section>
    </aside>
</div>
