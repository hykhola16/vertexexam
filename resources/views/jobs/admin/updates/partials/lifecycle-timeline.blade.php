<section class="jobs-create-card jobs-create-timeline">
    <div class="jobs-create-timeline__head">
        <div>
            <p class="jobs-create-eyebrow" style="margin-bottom:4px;">Lifecycle Timeline</p>
            <h2 class="jobs-create-sectiontitle" style="font-size:18px;">{{ $recruitment->title }}</h2>
            <p class="jobs-create-sectionhelp">Public ID {{ $recruitment->public_id }} • Current stage {{ ucwords(str_replace('_', ' ', $recruitment->current_stage ?? 'draft')) }} • {{ $recruitment->organization_name }}</p>
        </div>
        <div class="jobs-create-summarybar" style="margin-top:0;">
            <span>Publish: <strong>{{ $recruitment->publish_status }}</strong></span>
            <span>Verification: <strong>{{ $recruitment->verification_status }}</strong></span>
            <span>Updated: <strong>{{ optional($recruitment->updated_at)->format('d M Y h:i A') }}</strong></span>
        </div>
    </div>

    <div class="jobs-create-timeline__track">
        @foreach ($timeline as $timelineNode)
            <div class="jobs-create-timeline__node jobs-create-timeline__node--{{ \Illuminate\Support\Str::slug(strtolower($timelineNode['status'])) }}">
                <span class="jobs-create-timeline__status">{{ $timelineNode['status'] }}</span>
                <p class="jobs-create-timeline__title">{{ $timelineNode['label'] }}</p>
                <p class="jobs-create-timeline__meta">
                    {{ $timelineNode['date'] ?: 'Date not added yet' }}<br>
                    {{ $timelineNode['publish_status'] ?: 'Draft' }} • {{ $timelineNode['verification_status'] ?: 'Unverified' }}
                </p>
                <a href="{{ $timelineNode['edit_url'] }}" class="jobs-create-timeline__action">
                    {{ $timelineNode['status'] === 'Not Added' ? 'Add Stage' : 'Edit Stage' }}
                </a>
            </div>
        @endforeach
    </div>
</section>
