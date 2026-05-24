<x-layouts.partner-admin title="Partner Agreements" eyebrow="Agreements" heading="Partner agreements" subheading="Track agreement version, signing status, and stored legal records in the separate partner-admin console.">
    <section class="partner-card">
        <div class="partner-card__header">
            <div>
                <h2>Agreement template editor</h2>
                <p>{{ $usingCustomTemplate ? 'Custom override active. New signatures will use this edited template.' : 'Default Blade template active. Saving below will override it for future signatures.' }}</p>
            </div>
        </div>
        <form method="POST" action="{{ route('partner.admin.agreements.template') }}">
            @csrf
            <label class="partner-form-field">
                <span>Printable Agreement HTML / Blade</span>
                <textarea name="agreement_template_html" class="admin-input" rows="24" style="width:100%; min-height:560px; font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;">{{ old('agreement_template_html', $templateSource) }}</textarea>
            </label>
            <div class="partner-form-actions" style="margin-top:16px;">
                <button type="submit" class="primary-cta">Save Agreement Template</button>
            </div>
        </form>
        @if ($usingCustomTemplate)
            <form method="POST" action="{{ route('partner.admin.agreements.template') }}" style="margin-top:12px;">
                @csrf
                <input type="hidden" name="reset_template" value="1">
                <button type="submit" class="secondary-cta">Reset To Default Template</button>
            </form>
        @endif
    </section>

    <section class="partner-card">
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Partner</th>
                        <th>Version</th>
                        <th>Status</th>
                        <th>Signed At</th>
                        <th>PDF</th>
                        <th>PDF Hash</th>
                        <th>HTML Hash</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($agreements as $agreement)
                        <tr>
                            <td>{{ $agreement->partner?->name ?? 'Partner' }}</td>
                            <td>{{ $agreement->agreement_version }}</td>
                            <td>{{ ucfirst($agreement->status) }}</td>
                            <td>{{ optional($agreement->signed_at)->toDayDateTimeString() ?: 'Pending' }}</td>
                            <td>{{ $agreement->pdf_path ?: 'Not generated' }}</td>
                            <td>{{ $agreement->pdf_hash ?: 'NA' }}</td>
                            <td>{{ $agreement->canonical_html_hash ?: 'NA' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No agreement rows found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="partner-pagination">{{ $agreements->links() }}</div>
    </section>
</x-layouts.partner-admin>
