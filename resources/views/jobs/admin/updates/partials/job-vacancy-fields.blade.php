<div x-show="selectedType === 'job_vacancy' || activeTab === 'vacancy-details'" x-cloak class="jobs-create-main" style="gap:16px;">
    <section class="jobs-create-card jobs-create-section">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'calendar-days',
            'title' => '4. Vacancy Summary',
            'help' => 'Capture vacancy totals, dates, age rules and salary summary.',
        ])
        <div class="jobs-create-formgrid-4">
            <div class="jobs-create-field">
                <label class="jobs-create-label">Total Vacancies</label>
                <input type="text" name="total_vacancies" class="jobs-create-input" value="{{ old('total_vacancies', data_get($fieldDefaults, 'total_vacancies')) }}" placeholder="e.g. 14582">
                @error('total_vacancies')<p class="jobs-create-error">{{ $message }}</p>@enderror
            </div>
            <div class="jobs-create-field">
                <label class="jobs-create-label">Qualification</label>
                <input type="text" name="qualification" class="jobs-create-input" value="{{ old('qualification', data_get($fieldDefaults, 'qualification')) }}" placeholder="Graduate / 12th Pass / Group specific">
                @error('qualification')<p class="jobs-create-error">{{ $message }}</p>@enderror
            </div>
            <div class="jobs-create-field">
                <label class="jobs-create-label">Minimum Age</label>
                <input type="text" name="minimum_age" class="jobs-create-input" value="{{ old('minimum_age', data_get($fieldDefaults, 'minimum_age')) }}" placeholder="18">
            </div>
            <div class="jobs-create-field">
                <label class="jobs-create-label">Maximum Age</label>
                <input type="text" name="maximum_age" class="jobs-create-input" value="{{ old('maximum_age', data_get($fieldDefaults, 'maximum_age')) }}" placeholder="32 / 42">
            </div>
        </div>
        <div class="jobs-create-formgrid-4" style="margin-top:14px;">
            <div class="jobs-create-field"><label class="jobs-create-label">Application Start Date</label><input type="date" name="application_start_date" class="jobs-create-input" value="{{ old('application_start_date', data_get($fieldDefaults, 'application_start_date')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Application Last Date</label><input type="date" name="application_last_date" class="jobs-create-input" value="{{ old('application_last_date', data_get($fieldDefaults, 'application_last_date')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Fee Last Date</label><input type="date" name="fee_last_date" class="jobs-create-input" value="{{ old('fee_last_date', data_get($fieldDefaults, 'fee_last_date')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Primary Important Date</label><input type="date" name="primary_important_date" class="jobs-create-input" value="{{ old('primary_important_date', data_get($fieldDefaults, 'primary_important_date')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Correction Start Date</label><input type="date" name="correction_start_date" class="jobs-create-input" value="{{ old('correction_start_date', data_get($fieldDefaults, 'correction_start_date')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Correction Last Date</label><input type="date" name="correction_last_date" class="jobs-create-input" value="{{ old('correction_last_date', data_get($fieldDefaults, 'correction_last_date')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Tentative Exam Date</label><input type="date" name="tentative_exam_date" class="jobs-create-input" value="{{ old('tentative_exam_date', data_get($fieldDefaults, 'tentative_exam_date')) }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Admit Card Date</label><input type="date" name="admit_card_date" class="jobs-create-input" value="{{ old('admit_card_date', data_get($fieldDefaults, 'admit_card_date')) }}"></div>
        </div>
        <div class="jobs-create-formgrid-3" style="margin-top:14px;">
            <div class="jobs-create-field"><label class="jobs-create-label">Salary / Pay Scale</label><input type="text" name="salary_pay_scale" class="jobs-create-input" value="{{ old('salary_pay_scale', data_get($fieldDefaults, 'salary_pay_scale')) }}" placeholder="Pay Matrix / Pay Band"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Pay Level</label><input type="text" name="pay_level" class="jobs-create-input" value="{{ old('pay_level', data_get($fieldDefaults, 'pay_level')) }}" placeholder="Level 4-7"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Application Fee Summary</label><input type="text" name="application_fee_summary" class="jobs-create-input" value="{{ old('application_fee_summary') }}" placeholder="General ₹100 / Reserved exempted"></div>
        </div>
    </section>

    <section class="jobs-create-card jobs-create-section">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'graduation-cap',
            'title' => '5. Eligibility & Criteria',
            'help' => 'Use focused text blocks instead of one unreadable long field.',
        ])
        <div class="jobs-create-formgrid-2">
            <div class="jobs-create-field"><label class="jobs-create-label">Education Qualification</label><textarea name="education_qualification" class="jobs-create-textarea">{{ old('education_qualification') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Age Limit Details</label><textarea name="age_limit_details" class="jobs-create-textarea">{{ old('age_limit_details') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Age Relaxation Rules</label><textarea name="age_relaxation_rules" class="jobs-create-textarea">{{ old('age_relaxation_rules') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Nationality</label><textarea name="nationality" class="jobs-create-textarea">{{ old('nationality') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Domicile Requirement</label><textarea name="domicile_requirement" class="jobs-create-textarea">{{ old('domicile_requirement') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Experience Requirement</label><textarea name="experience_requirement" class="jobs-create-textarea">{{ old('experience_requirement') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Physical Eligibility</label><textarea name="physical_eligibility" class="jobs-create-textarea">{{ old('physical_eligibility') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Other Eligibility Conditions</label><textarea name="other_eligibility_conditions" class="jobs-create-textarea">{{ old('other_eligibility_conditions') }}</textarea></div>
        </div>
    </section>

    <section class="jobs-create-card jobs-create-section">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'list-checks',
            'title' => '6. Selection Process',
            'help' => 'Build repeatable ordered stages for the candidate journey.',
        ])
        <div class="jobs-create-repeater">
            <template x-for="(stage, index) in selectionStages" :key="'stage-' + index">
                <div class="jobs-create-repeatcard">
                    <div class="jobs-create-repeathead">
                        <p class="jobs-create-repeattitle">Selection Stage <span x-text="index + 1"></span></p>
                        <button type="button" class="jobs-create-dangerbtn" @click="removeRow('selectionStages', index)">{!! $icon('trash') !!}<span>Delete</span></button>
                    </div>
                    <div class="jobs-create-formgrid-2">
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Stage Title</label>
                            <input class="jobs-create-input" :name="'selection_stages[' + index + '][title]'" x-model="stage.title" placeholder="Tier 1 CBT / Skill Test">
                        </div>
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Short Description</label>
                            <input class="jobs-create-input" :name="'selection_stages[' + index + '][description]'" x-model="stage.description" placeholder="Describe this stage">
                        </div>
                    </div>
                </div>
            </template>
            <button type="button" class="jobs-create-addbtn" @click="addRow('selectionStages', { title: '', description: '' })">{!! $icon('plus') !!}<span>Add Selection Stage</span></button>
        </div>
    </section>

    <section class="jobs-create-card jobs-create-section">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'indian-rupee',
            'title' => '7. Application Fee Matrix',
            'help' => 'Capture structured fee rules instead of plain text only.',
        ])
        <div class="jobs-create-repeater">
            <template x-for="(fee, index) in feeRules" :key="'fee-' + index">
                <div class="jobs-create-repeatcard">
                    <div class="jobs-create-repeathead">
                        <p class="jobs-create-repeattitle">Fee Rule <span x-text="index + 1"></span></p>
                        <button type="button" class="jobs-create-dangerbtn" @click="removeRow('feeRules', index)">{!! $icon('trash') !!}<span>Delete</span></button>
                    </div>
                    <div class="jobs-create-formgrid-4">
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Category</label>
                            <select class="jobs-create-select" :name="'fee_rules[' + index + '][category]'" x-model="fee.category">
                                <option value="">Select category</option>
                                @foreach ($formOptions['feeCategories'] as $category)
                                    <option value="{{ $category }}">{{ $category }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Gender</label>
                            <select class="jobs-create-select" :name="'fee_rules[' + index + '][gender]'" x-model="fee.gender">
                                @foreach ($formOptions['genders'] as $gender)
                                    <option value="{{ $gender }}">{{ $gender }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Amount</label>
                            <input class="jobs-create-input" :name="'fee_rules[' + index + '][amount]'" x-model="fee.amount" placeholder="100">
                        </div>
                        <div class="jobs-create-field">
                            <label class="jobs-create-label">Currency</label>
                            <input class="jobs-create-input" :name="'fee_rules[' + index + '][currency]'" x-model="fee.currency" placeholder="INR">
                        </div>
                    </div>
                    <div class="jobs-create-field">
                        <label class="jobs-create-label">Notes</label>
                        <textarea class="jobs-create-textarea" :name="'fee_rules[' + index + '][notes]'" x-model="fee.notes"></textarea>
                    </div>
                </div>
            </template>
            <button type="button" class="jobs-create-addbtn" @click="addRow('feeRules', { category: '', gender: 'All', amount: '', currency: 'INR', exempted: false, notes: '' })">{!! $icon('plus') !!}<span>Add Fee Rule</span></button>
        </div>
    </section>

    <section class="jobs-create-card jobs-create-section">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'map-pin',
            'title' => '8. Vacancy Distribution',
            'help' => 'Scale from state-wise to post-wise breakdowns without page-level overflow.',
        ])
        <div class="jobs-create-tabs">
            @foreach ($formOptions['distributionTabs'] as $distributionTab)
                <button type="button" class="jobs-create-tab" :class="activeDistribution === '{{ $distributionTab['key'] }}' ? 'jobs-create-tab--active' : ''" @click="activeDistribution = '{{ $distributionTab['key'] }}'">{{ $distributionTab['label'] }}</button>
            @endforeach
        </div>

        @foreach ($formOptions['distributionTabs'] as $distributionTab)
            <div x-show="activeDistribution === '{{ $distributionTab['key'] }}'" x-cloak class="jobs-create-repeater">
                <template x-for="(row, index) in distributions['{{ $distributionTab['key'] }}']" :key="'{{ $distributionTab['key'] }}-' + index">
                    <div class="jobs-create-repeatcard">
                        <div class="jobs-create-repeathead">
                            <p class="jobs-create-repeattitle">{{ $distributionTab['label'] }} Row <span x-text="index + 1"></span></p>
                            <button type="button" class="jobs-create-dangerbtn" @click="removeDistributionRow('{{ $distributionTab['key'] }}', index)">{!! $icon('trash') !!}<span>Delete</span></button>
                        </div>
                        @if ($distributionTab['key'] === 'post')
                            <div class="jobs-create-formgrid-4">
                                <div class="jobs-create-field"><label class="jobs-create-label">Post Name</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][post_name]'" x-model="row.post_name"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Post Code</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][post_code]'" x-model="row.post_code"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Total</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][total]'" x-model="row.total"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">UR</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][ur]'" x-model="row.ur"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">OBC</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][obc]'" x-model="row.obc"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">EWS</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][ews]'" x-model="row.ews"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">SC</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][sc]'" x-model="row.sc"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">ST</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][st]'" x-model="row.st"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">PwD</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][pwd]'" x-model="row.pwd"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Other</label><input class="jobs-create-input" :name="'distribution_post[' + index + '][other]'" x-model="row.other"></div>
                            </div>
                        @else
                            <div class="jobs-create-formgrid-3">
                                <template x-if="'{{ $distributionTab['key'] }}' === 'district'">
                                    <div class="jobs-create-field"><label class="jobs-create-label">State</label><input class="jobs-create-input" :name="'distribution_district[' + index + '][state]'" x-model="row.state"></div>
                                </template>
                                <div class="jobs-create-field"><label class="jobs-create-label">{{ $distributionTab['key'] === 'state' ? 'State / Region' : ($distributionTab['key'] === 'department' ? 'Department' : ($distributionTab['key'] === 'category' ? 'Category' : ($distributionTab['key'] === 'gender' ? 'Gender' : ($distributionTab['key'] === 'zone' ? 'Zone / Region' : 'District')))) }}</label><input class="jobs-create-input" :name="'distribution_{{ $distributionTab['key'] }}[' + index + '][{{ $distributionTab['key'] === 'state' ? 'state' : ($distributionTab['key'] === 'department' ? 'department' : ($distributionTab['key'] === 'category' ? 'category' : ($distributionTab['key'] === 'gender' ? 'gender' : ($distributionTab['key'] === 'zone' ? 'zone' : 'district')))) }}]'" x-model="row.{{ $distributionTab['key'] === 'state' ? 'state' : ($distributionTab['key'] === 'department' ? 'department' : ($distributionTab['key'] === 'category' ? 'category' : ($distributionTab['key'] === 'gender' ? 'gender' : ($distributionTab['key'] === 'zone' ? 'zone' : 'district')))) }}"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Vacancy Count</label><input class="jobs-create-input" :name="'distribution_{{ $distributionTab['key'] }}[' + index + '][vacancy_count]'" x-model="row.vacancy_count"></div>
                                <div class="jobs-create-field"><label class="jobs-create-label">Notes</label><input class="jobs-create-input" :name="'distribution_{{ $distributionTab['key'] }}[' + index + '][notes]'" x-model="row.notes"></div>
                            </div>
                        @endif
                    </div>
                </template>
                <button type="button" class="jobs-create-addbtn" @click="addDistributionRow('{{ $distributionTab['key'] }}', {})">{!! $icon('plus') !!}<span>Add Row</span></button>
            </div>
        @endforeach

        <div class="jobs-create-summarybar">
            <span>Breakdown total: <strong x-text="distributionTotal(activeDistribution)"></strong></span>
            <span>Declared total vacancies: <strong x-text="totalVacancies()"></strong></span>
            <span>Difference: <strong x-text="breakdownDifference()"></strong></span>
        </div>
        <div class="jobs-create-warning" x-show="breakdownDifference() !== 0" x-cloak>Breakdown total and declared total vacancies do not match. Draft save stays allowed, but final publish should be reviewed.</div>
    </section>

    <section class="jobs-create-card jobs-create-section">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'files',
            'title' => '9. Required Documents',
            'help' => 'Maintain a structured checklist for applicants.',
        ])
        <div class="jobs-create-repeater">
            <template x-for="(documentRow, index) in requiredDocuments" :key="'doc-' + index">
                <div class="jobs-create-repeatcard">
                    <div class="jobs-create-repeathead">
                        <p class="jobs-create-repeattitle">Document <span x-text="index + 1"></span></p>
                        <button type="button" class="jobs-create-dangerbtn" @click="removeRow('requiredDocuments', index)">{!! $icon('trash') !!}<span>Delete</span></button>
                    </div>
                    <div class="jobs-create-formgrid-3">
                        <div class="jobs-create-field"><label class="jobs-create-label">Document Name</label><input class="jobs-create-input" :name="'required_documents[' + index + '][name]'" x-model="documentRow.name"></div>
                        <div class="jobs-create-field"><label class="jobs-create-label">Required / Optional</label><select class="jobs-create-select" :name="'required_documents[' + index + '][required]'" x-model="documentRow.required"><option value="1">Required</option><option value="0">Optional</option></select></div>
                        <div class="jobs-create-field"><label class="jobs-create-label">Notes</label><input class="jobs-create-input" :name="'required_documents[' + index + '][notes]'" x-model="documentRow.notes"></div>
                    </div>
                </div>
            </template>
            <button type="button" class="jobs-create-addbtn" @click="addRow('requiredDocuments', { name: '', required: true, notes: '' })">{!! $icon('plus') !!}<span>Add Document</span></button>
        </div>
    </section>

    <section class="jobs-create-card jobs-create-section">
        @include('jobs.admin.updates.partials.section-heading', [
            'iconName' => 'wallet-cards',
            'title' => '10. Salary & Benefits',
            'help' => 'Capture structured compensation information for schema readiness and public detail pages.',
        ])
        <div class="jobs-create-formgrid-4">
            <div class="jobs-create-field"><label class="jobs-create-label">Basic Pay</label><input type="text" name="basic_pay" class="jobs-create-input" value="{{ old('basic_pay') }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Salary Range Minimum</label><input type="text" name="salary_range_minimum" class="jobs-create-input" value="{{ old('salary_range_minimum') }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Salary Range Maximum</label><input type="text" name="salary_range_maximum" class="jobs-create-input" value="{{ old('salary_range_maximum') }}"></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Grade Pay</label><input type="text" name="grade_pay" class="jobs-create-input" value="{{ old('grade_pay') }}"></div>
        </div>
        <div class="jobs-create-formgrid-2" style="margin-top:14px;">
            <div class="jobs-create-field"><label class="jobs-create-label">Allowances</label><textarea name="allowances" class="jobs-create-textarea">{{ old('allowances') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Benefits</label><textarea name="benefits" class="jobs-create-textarea">{{ old('benefits') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Career Growth</label><textarea name="career_growth" class="jobs-create-textarea">{{ old('career_growth') }}</textarea></div>
            <div class="jobs-create-field"><label class="jobs-create-label">Pension / NPS / Probation</label><textarea name="pension_probation" class="jobs-create-textarea">{{ old('pension_probation') }}</textarea></div>
        </div>
    </section>
</div>
