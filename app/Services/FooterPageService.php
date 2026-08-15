<?php

namespace App\Services;

use App\Models\FooterPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class FooterPageService
{
    protected function defaultPages(): array
    {
        return [
            [
                'key' => 'terms_and_conditions',
                'title' => 'Terms & Conditions',
                'slug' => 'terms-and-conditions',
                'nav_label' => 'Terms & Conditions',
                'footer_section' => 'legal',
                'sort_order' => 10,
                'html_content' => '',
            ],
            [
                'key' => 'privacy_policy',
                'title' => 'Privacy Policy',
                'slug' => 'privacy-policy',
                'nav_label' => 'Privacy Policy',
                'footer_section' => 'legal',
                'sort_order' => 20,
                'html_content' => $this->defaultPrivacyHtml(),
            ],
            [
                'key' => 'contact_us',
                'title' => 'Contact Us',
                'slug' => 'contact-us',
                'nav_label' => 'Contact Us',
                'footer_section' => 'support',
                'sort_order' => 10,
                'html_content' => '',
            ],
            [
                'key' => 'faq',
                'title' => 'FAQ',
                'slug' => 'faq',
                'nav_label' => 'FAQ',
                'footer_section' => 'support',
                'sort_order' => 20,
                'html_content' => $this->defaultFaqHtml(),
            ],
            [
                'key' => 'refund_and_cancellation',
                'title' => 'Refund and Cancellation',
                'slug' => 'refund-and-cancellation',
                'nav_label' => 'Refund and Cancellation',
                'footer_section' => 'legal',
                'sort_order' => 30,
                'html_content' => '',
            ],
        ];
    }

    public function ensureDefaults(): void
    {
        if (! Schema::hasTable('footer_pages')) {
            return;
        }

        foreach ($this->defaultPages() as $page) {
            $record = FooterPage::query()->firstOrCreate(
                ['key' => $page['key']],
                [
                    'title' => $page['title'],
                    'slug' => $page['slug'],
                    'nav_label' => $page['nav_label'],
                    'footer_section' => $page['footer_section'],
                    'html_content' => $page['html_content'],
                    'is_active' => true,
                    'show_in_footer' => true,
                    'is_system' => true,
                    'sort_order' => $page['sort_order'],
                ]
            );

            $updates = [];

            if (! $record->is_system) {
                $updates['is_system'] = true;
            }

            if (! filled($record->slug)) {
                $updates['slug'] = $page['slug'];
            }

            if (! filled($record->nav_label)) {
                $updates['nav_label'] = $page['nav_label'];
            }

            if (! filled($record->footer_section)) {
                $updates['footer_section'] = $page['footer_section'];
            }

            if ($record->sort_order === null) {
                $updates['sort_order'] = $page['sort_order'];
            }

            if (! filled($record->html_content) && filled($page['html_content'])) {
                $updates['html_content'] = $page['html_content'];
            }

            if ($updates !== []) {
                $record->update($updates);
            }
        }
    }

    public function adminPages(): Collection
    {
        $this->ensureDefaults();

        return FooterPage::query()->ordered()->get();
    }

    public function footerPagesForSection(string $section): Collection
    {
        $this->ensureDefaults();

        return FooterPage::query()
            ->where('is_active', true)
            ->where('show_in_footer', true)
            ->where('footer_section', $section)
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();
    }

    public function defaultPage(string $key): ?FooterPage
    {
        $this->ensureDefaults();

        return FooterPage::query()
            ->where('key', $key)
            ->where('is_active', true)
            ->first();
    }

    public function customPageBySlug(string $slug): ?FooterPage
    {
        $this->ensureDefaults();

        return FooterPage::query()
            ->whereNull('key')
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();
    }

    public function resolvePublicUrl(FooterPage $page): string
    {
        return match ((string) $page->key) {
            'terms_and_conditions' => route('legal.terms'),
            'privacy_policy' => route('legal.privacy'),
            'contact_us' => route('legal.contact'),
            'faq' => route('legal.faq'),
            'refund_and_cancellation' => route('legal.refund'),
            default => route('footer-pages.show', $page),
        };
    }

    protected function defaultFaqHtml(): string
    {
        return <<<'HTML'
<main style="max-width:960px;margin:0 auto;padding:32px 20px 64px;font-family:Arial,sans-serif;color:#0f172a;line-height:1.7;background:#ffffff;">
    <section style="background:linear-gradient(135deg,#eff6ff 0%,#fff7ed 100%);border:1px solid #dbeafe;border-radius:24px;padding:28px 24px;margin-bottom:24px;">
        <p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#2563eb;">VertexExam FAQ</p>
        <h1 style="margin:0 0 12px;font-size:32px;line-height:1.2;color:#111827;">Frequently Asked Questions</h1>
        <p style="margin:0;font-size:16px;color:#334155;">
            Quick help for Premium plans, AI Coins, billing, login, mock tests, and support inside the VertexExam Android app.
        </p>
    </section>

    <section style="display:grid;gap:16px;">
        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">1. What do I get with VertexExam Premium?</h2>
            <p style="margin:0;color:#475569;">
                VertexExam Premium unlocks AI Mentor access, premium practice features, and more personalized recommendations designed for regular exam preparation.
            </p>
        </article>

        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">2. How do Premium and AI Coin purchases work on Android?</h2>
            <p style="margin:0;color:#475569;">
                All digital purchases inside the Android app are processed through Google Play Billing only. The app waits for server verification before unlocking Premium or adding AI Coins.
            </p>
        </article>

        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">3. I paid successfully but access or coins did not update yet. What should I do?</h2>
            <p style="margin:0;color:#475569;">
                Please reopen the app with an active internet connection and log in again if needed. VertexExam retries pending Google Play purchase verification so that successful purchases can be restored safely from the backend.
            </p>
        </article>

        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">4. Can I buy AI Coins more than once?</h2>
            <p style="margin:0;color:#475569;">
                Yes. AI Coins are consumable purchases, so you can purchase them multiple times. New coins are added to your existing balance only after Google Play verification succeeds.
            </p>
        </article>

        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">5. Where can I see my active plan and remaining AI Coins?</h2>
            <p style="margin:0;color:#475569;">
                Open the Profile page in the Android app to see your Premium status, validity date, and current AI Coin balance.
            </p>
        </article>

        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">6. How do refunds or subscription cancellations work?</h2>
            <p style="margin:0;color:#475569;">
                Refund and cancellation handling for Android digital purchases follows Google Play policies. You can use the Refund / Cancellation Help option in the Profile page for more guidance.
            </p>
        </article>

        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">7. What if I am unable to log in or the app shows an API connection issue?</h2>
            <p style="margin:0;color:#475569;">
                Make sure your internet connection is stable and try again after reopening the app. If the issue continues, use Contact Support and share a screenshot of the error for faster help.
            </p>
        </article>

        <article style="border:1px solid #e5e7eb;border-radius:18px;padding:20px;background:#ffffff;">
            <h2 style="margin:0 0 10px;font-size:20px;color:#111827;">8. Will my mock tests, mentor history, and community activity remain safe after upgrading?</h2>
            <p style="margin:0;color:#475569;">
                Yes. Your account data, mock attempts, mentor usage, and community activity stay linked to your VertexExam account. Purchasing Premium does not reset your preparation history.
            </p>
        </article>
    </section>
</main>
HTML;
    }

    protected function defaultPrivacyHtml(): string
    {
        return <<<'HTML'
<main style="max-width:960px;margin:0 auto;padding:32px 20px 64px;font-family:Arial,sans-serif;color:#0f172a;line-height:1.7;background:#ffffff;">
    <h1 style="font-size:32px;line-height:1.2;margin:0 0 8px;">VertexExam Privacy Policy</h1>
    <p style="color:#475569;margin:0 0 28px;">Effective 7 August 2026. This policy describes how VertexExam handles personal data in its website and Android app.</p>

    <h2 style="font-size:21px;margin-top:26px;">Data we collect</h2>
    <p>We collect account and verification details such as name, email, mobile number, password hash, selected exam, optional profile information, device/session identifiers, and support messages. We also process study activity including practice answers, mock attempts, scores, AI Mentor prompts and responses, community posts, reports, and moderation records.</p>

    <h2 style="font-size:21px;margin-top:26px;">Payments and subscriptions</h2>
    <p>Google Play processes auto-renewing Android subscriptions. Cashfree processes eligible prepaid alternative-billing orders. We receive transaction identifiers, product, amount, payment status, renewal or cancellation state, and fraud/compliance signals. We do not store full card, bank, or UPI credentials.</p>

    <h2 style="font-size:21px;margin-top:26px;">How data is used and shared</h2>
    <p>We use data to authenticate users, personalize preparation, score assessments, operate Vini AI, moderate community content, deliver notifications, prevent abuse, provide support, verify payments, and meet legal obligations. Data is shared only as needed with infrastructure, analytics, communication, AI, payment, fraud-prevention, and legal/compliance service providers acting under applicable terms.</p>

    <h2 style="font-size:21px;margin-top:26px;">AI and community safety</h2>
    <p>Vini AI responses may be generated using third-party AI services and can be inaccurate. Avoid entering sensitive personal information. Reported AI responses and community content may be reviewed by authorized moderators. Automated and manual controls may restrict unsafe, abusive, deceptive, or unlawful activity.</p>

    <h2 style="font-size:21px;margin-top:26px;">Retention and security</h2>
    <p>We retain account and learning data while your account is active and only as long as needed afterward for service, security, dispute, tax, payment, and legal purposes. Deletion-request identity snapshots are anonymized when deletion is processed, and the remaining proof record is scheduled for purge after 90 days. Transaction records may be retained longer where law requires. We use access controls, encryption in transit, hashed passwords, audit logs, and operational monitoring, but no system can guarantee absolute security.</p>

    <h2 style="font-size:21px;margin-top:26px;">Your choices and rights</h2>
    <p>You can update profile data, manage communication permissions, report or delete your community content, and request account deletion. To schedule deletion without signing in, use <a href="/delete-account">Delete Account</a>. A 7-day withdrawal window applies before processing. You may contact <a href="mailto:support@vertexexam.in">support@vertexexam.in</a> for access, correction, deletion, or privacy questions.</p>

    <h2 style="font-size:21px;margin-top:26px;">Children and policy updates</h2>
    <p>VertexExam is not intended for children below the minimum age permitted to consent to online services under applicable law without parent or guardian authorization. We may update this policy as the product or legal requirements change; the effective date above will be revised for material changes.</p>
</main>
HTML;
    }

    public function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'footer-page';
        $slug = $base;
        $counter = 2;

        while (
            FooterPage::query()
                ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
