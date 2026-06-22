<section class="jobs-analytics-card jobs-analytics-toolbar">
    <form method="GET" class="jobs-analytics-filters">
        <div class="jobs-analytics-field">
            <label for="from">From</label>
            <input id="from" type="date" name="from" value="{{ request('from', optional($range['from'] ?? null)->toDateString()) }}">
        </div>
        <div class="jobs-analytics-field">
            <label for="to">To</label>
            <input id="to" type="date" name="to" value="{{ request('to', optional($range['to'] ?? null)->toDateString()) }}">
        </div>
        <div class="jobs-analytics-field">
            <label for="channel">Channel</label>
            <select id="channel" name="channel">
                <option value="">All Channels</option>
                <option value="web_push" @selected(request('channel') === 'web_push')>Web Push</option>
                <option value="mobile_push" @selected(request('channel') === 'mobile_push')>Mobile Push</option>
            </select>
        </div>
        <div class="jobs-analytics-field">
            <label for="provider">Provider</label>
            <select id="provider" name="provider">
                <option value="">All Providers</option>
                <option value="web_push" @selected(request('provider') === 'web_push')>Web Push</option>
                <option value="onesignal" @selected(request('provider') === 'onesignal')>OneSignal</option>
            </select>
        </div>
        <div class="jobs-analytics-actions" style="align-items:end;">
            <button type="submit" class="jobs-analytics-btn--primary">Apply Filters</button>
            <a href="{{ url()->current() }}" class="jobs-analytics-btn">Reset</a>
        </div>
    </form>
</section>
