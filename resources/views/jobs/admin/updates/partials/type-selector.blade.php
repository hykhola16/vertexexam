<section class="jobs-create-card jobs-create-section">
    @include('jobs.admin.updates.partials.section-heading', [
        'iconName' => 'file-text',
        'title' => '1. Choose Update Type',
        'help' => 'Select the type first. The form will show only the relevant fields.',
    ])

    <input type="hidden" name="update_type" x-model="selectedType">

    <div class="jobs-create-typegrid">
        @foreach ($updateTypes as $type)
            <label
                class="jobs-create-typetile"
                :style="selectedType === '{{ $type['value'] }}' ? 'border:2px solid {{ $type['accent'] }};background:{{ $type['soft'] }};box-shadow:0 12px 24px color-mix(in srgb, {{ $type['accent'] }} 12%, transparent);' : ''"
            >
                <input type="radio" class="jobs-create-typeradio" value="{{ $type['value'] }}" x-model="selectedType">
                <span class="jobs-create-typeicon" style="background: {{ $type['soft'] }}; color: {{ $type['accent'] }};">
                    {!! $icon($type['icon']) !!}
                </span>
                <span>
                    <span class="jobs-create-typetitle">{{ $type['label'] }}</span>
                    <span class="jobs-create-typedesc">{{ $type['description'] }}</span>
                </span>
                <span class="jobs-create-typecheck" x-show="selectedType === '{{ $type['value'] }}'" style="color: {{ $type['accent'] }};">
                    {!! $icon('check-circle') !!}
                </span>
            </label>
        @endforeach
    </div>
    @error('update_type')
        <p class="jobs-create-error">{{ $message }}</p>
    @enderror
</section>
