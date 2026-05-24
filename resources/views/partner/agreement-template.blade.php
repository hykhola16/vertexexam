<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Vertex Exam Partner Agreement</title>
    <style>
        @page {
            size: A4;
            margin: 12mm 10mm 14mm 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 8.5pt;
            line-height: 1.35;
            color: #111827;
            background: #ffffff;
        }

        .page {
            page-break-after: always;
            min-height: 270mm;
            position: relative;
            padding: 0;
        }

        .page:last-child {
            page-break-after: auto;
        }

        .brand-header {
            border-bottom: 1px solid #6d28d9;
            padding-bottom: 5px;
            margin-bottom: 8px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
        }

        .brand-title {
            font-size: 13pt;
            font-weight: 700;
            color: #4c1d95;
            margin: 0;
        }

        .brand-subtitle {
            font-size: 7.5pt;
            color: #374151;
            margin-top: 2px;
        }

        .doc-meta {
            text-align: right;
            font-size: 7.2pt;
            color: #374151;
        }

        h1 {
            font-size: 14pt;
            color: #4c1d95;
            text-align: center;
            margin: 10px 0 8px;
            text-transform: uppercase;
        }

        h2 {
            font-size: 10.5pt;
            color: #4c1d95;
            margin: 8px 0 5px;
            border-bottom: 1px solid #ddd6fe;
            padding-bottom: 3px;
        }

        h3 {
            font-size: 9.2pt;
            color: #312e81;
            margin: 6px 0 4px;
        }

        p {
            margin: 4px 0;
            text-align: justify;
        }

        ul,
        ol {
            margin: 4px 0 4px 14px;
            padding: 0;
        }

        li {
            margin: 2px 0;
            text-align: justify;
        }

        .box {
            border: 1px solid #ddd6fe;
            background: #faf5ff;
            padding: 6px;
            border-radius: 6px;
            margin: 6px 0;
        }

        .warning {
            border: 1px solid #f59e0b;
            background: #fffbeb;
            padding: 6px;
            border-radius: 6px;
            margin: 6px 0;
        }

        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0;
        }

        th,
        td {
            border: 1px solid #d1d5db;
            padding: 4px;
            vertical-align: top;
            font-size: 7.8pt;
        }

        th {
            background: #ede9fe;
            color: #312e81;
            font-weight: 700;
        }

        .signature-box {
            border: 1px solid #9ca3af;
            min-height: 72px;
            padding: 6px;
            margin-top: 8px;
        }

        .footer {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            border-top: 1px solid #ddd6fe;
            padding-top: 4px;
            font-size: 6.8pt;
            color: #4b5563;
            text-align: center;
        }

        .small {
            font-size: 7.2pt;
            color: #4b5563;
        }

        .center {
            text-align: center;
        }

        .bold {
            font-weight: 700;
        }

        .muted {
            color: #6b7280;
        }

        .watermark {
            position: absolute;
            top: 45%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 42pt;
            color: rgba(109, 40, 217, 0.04);
            transform: rotate(-25deg);
            z-index: -1;
            font-weight: 700;
        }
    </style>
</head>
<body>

@php
    $agreementVersion = $agreementVersion ?? 'v1.0';
    $signedAt = $signedAt ?? now()->timezone('Asia/Calcutta')->format('d M Y, h:i A');
    $agreementHash = $agreementHash ?? 'PENDING_CANONICAL_HASH';
    $pdfFileHash = $pdfFileHash ?? 'PENDING_PDF_FILE_HASH';
    $partnerUid = $partner->partner_uid ?? 'VP000000';
    $partnerName = $partner->name ?? 'Partner Name';
    $referralCode = $partner->referral_code ?? 'CODE';
    $maskedPan = $maskedPan ?? 'ABCDE****F';
    $maskedMobile = $maskedMobile ?? '827****745';
    $maskedEmail = $maskedEmail ?? 'pa****@example.com';
    $ipAddress = $ipAddress ?? request()->ip();
    $userAgent = $userAgent ?? substr(request()->userAgent() ?? 'Unknown Device', 0, 120);
@endphp

<!-- PAGE 1 -->
<section class="page">
    <div class="watermark">VERTEX EXAM</div>
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam</p>
            <p class="brand-subtitle">Business Name: Vertex Groups | Website: vertexexam.in</p>
            <p class="brand-subtitle">Support: support@vertexexam.in | Contact: 8278282745</p>
        </div>
        <div class="doc-meta">
            <div>Agreement Version: {{ $agreementVersion }}</div>
            <div>Partner UID: {{ $partnerUid }}</div>
            <div>Referral Code: {{ $referralCode }}</div>
        </div>
    </div>

    <h1>Vertex Exam Partner Program Agreement</h1>

    <div class="box">
        <p><strong>This Partner Program Agreement</strong> is entered into electronically between <strong>Vertex Groups</strong>, operating the education platform under the brand name <strong>Vertex Exam</strong>, website <strong>vertexexam.in</strong>, support email <strong>support@vertexexam.in</strong>, contact number <strong>8278282745</strong>, represented by Business Owner <strong>Harish Yadav</strong>, hereinafter referred to as <strong>"Company", "Vertex Exam", "we", "us" or "our"</strong>, and the individual or entity whose details are recorded in the Partner dashboard, hereinafter referred to as <strong>"Partner", "you" or "your"</strong>.</p>
    </div>

    <h2>1. Purpose of Agreement</h2>
    <p>This Agreement governs the Partner's participation in the Vertex Exam Partner Program, including referral promotion, student onboarding, referral-code usage, partner discount benefits, commission eligibility, KYC obligations, payout rules, compliance responsibilities, restrictions, data protection, electronic signing and termination rights.</p>

    <h2>2. Effective Date</h2>
    <p>This Agreement becomes effective from the date and time on which the Partner verifies the OTP and electronically signs this Agreement through the Vertex Exam Partner dashboard. The electronic signing record, OTP verification log, IP address, user agent, timestamp, agreement version, canonical HTML hash and PDF file hash shall form part of the binding record of acceptance.</p>

    <h2>3. Parties</h2>
    <table>
        <tr>
            <th>Company</th>
            <td>Vertex Groups, operating under brand name Vertex Exam</td>
        </tr>
        <tr>
            <th>Website</th>
            <td>vertexexam.in</td>
        </tr>
        <tr>
            <th>Business Owner</th>
            <td>Harish Yadav</td>
        </tr>
        <tr>
            <th>Support Email</th>
            <td>support@vertexexam.in</td>
        </tr>
        <tr>
            <th>Contact Number</th>
            <td>8278282745</td>
        </tr>
        <tr>
            <th>Partner UID</th>
            <td>{{ $partnerUid }}</td>
        </tr>
        <tr>
            <th>Partner Name</th>
            <td>{{ $partnerName }}</td>
        </tr>
        <tr>
            <th>Partner Referral Code</th>
            <td>{{ $referralCode }}</td>
        </tr>
    </table>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 2 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Definitions and Interpretation</p>
        </div>
        <div class="doc-meta">Page 2</div>
    </div>

    <h2>4. Definitions</h2>
    <p>For the purposes of this Agreement, unless the context otherwise requires, the following terms shall have the meanings assigned below:</p>
    <table>
        <tr><th>Term</th><th>Meaning</th></tr>
        <tr><td>Agreement</td><td>This Vertex Exam Partner Program Agreement, including all annexures, policies, digital logs and future amendments accepted by the Partner.</td></tr>
        <tr><td>Partner</td><td>The approved individual/entity participating in the Vertex Exam Partner Program.</td></tr>
        <tr><td>Student</td><td>A user or learner who registers, uses, purchases or subscribes to Vertex Exam products/services.</td></tr>
        <tr><td>Referral Code</td><td>A unique 6 to 8 character code assigned to or selected by the Partner, subject to Company approval and system availability.</td></tr>
        <tr><td>Referral Link</td><td>A unique tracking URL generated using the Partner's referral code.</td></tr>
        <tr><td>Valid Referral</td><td>A student registration attributed to a Partner under the Company's attribution rules and not disqualified due to fraud, self-referral, expiry or policy violation.</td></tr>
        <tr><td>Premium Purchase</td><td>A successful paid purchase/subscription of a Vertex Exam premium plan by a referred student.</td></tr>
        <tr><td>Commission</td><td>The referral earning payable to a Partner subject to eligibility, approval, refund, clawback, TDS and payout rules.</td></tr>
        <tr><td>KYC</td><td>Know Your Customer documents including PAN, address proof front and back, and payout identity details such as UPI or bank information requested by the Company.</td></tr>
        <tr><td>Dashboard</td><td>The online portal provided to the Partner for viewing referral status, earnings, KYC status, agreement status and payout information.</td></tr>
        <tr><td>OTP</td><td>One Time Password used for verification and electronic signing.</td></tr>
    </table>

    <h2>5. Interpretation</h2>
    <ol>
        <li>Headings are for convenience only and shall not affect interpretation.</li>
        <li>Singular includes plural and plural includes singular wherever the context permits.</li>
        <li>References to "including" shall mean "including without limitation".</li>
        <li>Electronic logs, audit trails, OTP records, server timestamps and system-generated reports may be used as evidence of actions taken under this Agreement.</li>
    </ol>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 3 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Partner Eligibility and Onboarding</p>
        </div>
        <div class="doc-meta">Page 3</div>
    </div>

    <h2>6. Eligibility</h2>
    <p>The Partner confirms that they are legally competent to enter into this Agreement, have provided correct details, and are not prohibited by law, contract or any third-party obligation from participating in the Partner Program.</p>

    <h2>7. Partner Categories</h2>
    <p>The Company may allow participation by students, teachers, coaching centres, creators, Telegram/community admins, influencers, cyber cafes, education consultants, marketing associates or other persons/entities approved by the Company.</p>

    <h2>8. Application Review</h2>
    <ol>
        <li>Submission of an application does not guarantee approval.</li>
        <li>The Company may approve, reject, hold, suspend or request additional information at its sole discretion.</li>
        <li>The Company may contact the Partner for discussion, verification or clarification before approval.</li>
        <li>The Company may record internal review notes, KYC observations and approval reasons.</li>
    </ol>

    <h2>9. Partner Status</h2>
    <table>
        <tr><th>Status</th><th>Meaning</th></tr>
        <tr><td>Pending Review</td><td>Application submitted and awaiting review.</td></tr>
        <tr><td>Hold</td><td>Application requires correction, resubmission or clarification.</td></tr>
        <tr><td>Approved Pending Agreement</td><td>Application approved but agreement signing is pending.</td></tr>
        <tr><td>Approved</td><td>Partner is active after OTP-based agreement signing.</td></tr>
        <tr><td>Rejected</td><td>Application rejected by the Company.</td></tr>
        <tr><td>Suspended</td><td>Partner access, referral tracking or payout may be restricted.</td></tr>
    </table>

    <h2>10. No Right to Approval</h2>
    <p>The Partner acknowledges that approval is not automatic and Vertex Exam reserves the right to refuse participation without obligation to provide detailed reasons where commercial, compliance, risk, fraud or policy considerations apply.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 4 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">KYC, PAN, UPI and Bank Verification</p>
        </div>
        <div class="doc-meta">Page 4</div>
    </div>

    <h2>11. KYC Requirement</h2>
    <p>The Partner agrees to submit accurate KYC information including PAN number, UPI ID or bank details, address details, PAN proof, and address proof front/back as requested by the Company.</p>

    <h2>12. Accuracy of KYC</h2>
    <ol>
        <li>The Partner shall ensure that all KYC details are true, complete and up to date.</li>
        <li>Incorrect, fake, forged, altered, expired or mismatched documents may lead to hold, rejection, suspension, payout freeze or termination.</li>
        <li>The Company may request re-upload or re-verification at any time.</li>
    </ol>

    <h2>13. PAN and Tax Identity</h2>
    <p>The Partner acknowledges that PAN details may be used for payout compliance, tax reporting, TDS calculation, audit and regulatory purposes. The Partner is responsible for ensuring PAN belongs to the Partner or legally authorised payee.</p>

    <h2>14. UPI and Bank Details</h2>
    <ol>
        <li>Payouts shall be made only to approved UPI/bank details available in the Partner account.</li>
        <li>Company may refuse payout to unverified, suspicious, third-party or mismatched payment details.</li>
        <li>Change of UPI, PAN or bank details may require OTP verification, additional KYC and admin approval.</li>
    </ol>

    <h2>15. KYC Storage</h2>
    <p>KYC documents may be compressed, converted, stored in private storage and accessed only by authorised Company personnel or systems for verification, compliance, audit and payout purposes.</p>

    <div class="warning">
        <p><strong>Important:</strong> The Company shall not be responsible for payout delay caused by incorrect PAN, UPI, bank details, KYC mismatch, technical failure, payment gateway delay, bank downtime or legal/compliance checks.</p>
    </div>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 5 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Referral Code and Referral Link</p>
        </div>
        <div class="doc-meta">Page 5</div>
    </div>

    <h2>16. Referral Code</h2>
    <p>The Partner may select or receive a unique referral code subject to system availability, uniqueness, Company policy and approval. A referral code may be rejected, modified, disabled or reserved by the Company if it is misleading, offensive, infringing, impersonating, illegal or risky.</p>

    <h2>17. Referral Code Restrictions</h2>
    <ol>
        <li>The Partner shall not use referral codes that imitate Vertex Exam, Government agencies, official exam bodies, competitors, public institutions or third-party brands.</li>
        <li>The Partner shall not use words implying guaranteed selection, government affiliation, official endorsement or misleading claims.</li>
        <li>The Company may disable a referral code without prior notice in case of abuse, fraud, legal risk or brand misuse.</li>
    </ol>

    <h2>18. Referral Link Usage</h2>
    <p>The Partner may share the approved referral link/code through lawful channels such as personal network, social media, coaching/community groups, educational content, website, video description or other permitted promotional mediums.</p>

    <h2>19. Last-Click Attribution</h2>
    <p>If a student clicks multiple partner links before registration, the latest valid partner referral click may receive attribution as per the Company's last-click attribution system, subject to fraud checks, cookie validity and registration timing.</p>

    <h2>20. No Guaranteed Tracking</h2>
    <p>The Partner acknowledges that tracking may fail due to cookie deletion, browser privacy settings, ad blockers, network issues, duplicate accounts, device changes, unauthorised modifications, expired referral window or technical limitations. The Company shall rely on its server-side records as final.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 6 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Pricing, Discount and Student Benefits</p>
        </div>
        <div class="doc-meta">Page 6</div>
    </div>

    <h2>21. Student Pricing Snapshot</h2>
    <p>As per current business policy, normal and partner-discount pricing may be displayed in the platform settings and checkout screens. The Company may update pricing, plans, validity, benefits, coins, features and discount structures from time to time.</p>

    <table>
        <tr><th>Plan Channel</th><th>Normal Price</th><th>Partner Referral Price</th></tr>
        <tr><td>Website Monthly Plan</td><td>&#8377;129</td><td>&#8377;99</td></tr>
        <tr><td>Android Monthly Plan</td><td>&#8377;149</td><td>&#8377;119</td></tr>
    </table>

    <h2>22. Discount Priority</h2>
    <ol>
        <li>Approved partner referral discount may receive highest priority where eligible.</li>
        <li>Student referral discount may apply where partner referral is not valid.</li>
        <li>Default discount may apply where no valid referral exists.</li>
        <li>Discounts are not guaranteed and may depend on platform, plan type, gateway limitations, user eligibility and technical availability.</li>
    </ol>

    <h2>23. No Right Over Pricing</h2>
    <p>The Partner shall have no ownership or control over Vertex Exam pricing. The Company may modify plan price, discount, validity, feature, offer, coupon, commission or eligibility without requiring Partner consent.</p>

    <h2>24. Android and App Store Limitations</h2>
    <p>Where payments are processed through app stores, Google Play Billing, third-party gateways or external platforms, pricing, discount visibility, renewal handling and refund status may depend on those external systems and applicable policies.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 7 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Commission Eligibility</p>
        </div>
        <div class="doc-meta">Page 7</div>
    </div>

    <h2>25. Commission Basis</h2>
    <p>The Partner may earn commission on successful premium purchases made by eligible referred students, subject to attribution rules, 30-day conversion rules, refund rules, fraud checks, admin approval, payout threshold, TDS and this Agreement.</p>

    <h2>26. Default Commission</h2>
    <p>The current default commission may be &#8377;15 per eligible successful monthly premium purchase, unless modified by plan, platform, campaign, admin setting, special offer or updated Company policy.</p>

    <h2>27. Plan-Based Commission</h2>
    <p>The Company may configure different commission amounts or percentages for monthly, 3-month, yearly, website, Android, promotional, trial, renewal, upgrade or special plans. The applicable commission shall be the commission recorded by the Company system at the time of eligible transaction.</p>

    <h2>28. Lifetime Commission</h2>
    <p>If a referred student becomes premium within the Company-defined valid window, the Partner may be eligible for commission on future successful renewals, repurchases or upgrades by that student, subject to continued Partner eligibility and compliance.</p>

    <h2>29. No Commission Guarantee</h2>
    <p>No commission is guaranteed merely because a link was clicked, a student registered, a student viewed a plan, a student used a discount, a transaction was attempted, or a payment was initiated. Commission becomes eligible only after successful payment confirmation and applicable checks.</p>

    <h2>30. Commission Approval</h2>
    <p>Commission may remain pending until approved by system or admin review. Suspicious, refunded, disputed, failed, duplicate, self-referral, policy-violating or expired transactions may be rejected, held, reversed or clawed back.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 8 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">30-Day Conversion Rule</p>
        </div>
        <div class="doc-meta">Page 8</div>
    </div>

    <h2>31. Valid Conversion Window</h2>
    <p>If a student registers through a valid Partner referral, the student must become premium within the Company-defined conversion window, currently 30 days from registration, for the Partner to qualify for commission and future lifetime commission eligibility.</p>

    <h2>32. Expired Referral</h2>
    <p>If the referred student does not purchase a premium plan within 30 days, the referral may be marked as <strong>expired_no_purchase</strong>. Such student may be moved from active referral list to expired/deleted referral section in the Partner dashboard.</p>

    <h2>33. Purchase After Expiry</h2>
    <p>If the student purchases premium after the 30-day window, the Partner shall not be entitled to commission for that purchase, and the student shall not be entitled to partner-specific discount solely on the basis of expired referral. The student may be eligible for other default or student-referral offers as per platform rules.</p>

    <h2>34. Dashboard Visibility</h2>
    <p>Expired referrals may remain visible in masked form for reporting purposes. The Company may show limited details such as masked mobile, masked email, registration date, expiry date and reason for expiry.</p>

    <h2>35. No Manual Claim</h2>
    <p>The Partner shall not claim commission manually for expired, untracked, late, duplicate or invalid referrals unless specifically approved by the Company in writing or through admin exception.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 9 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Payouts and Withdrawal</p>
        </div>
        <div class="doc-meta">Page 9</div>
    </div>

    <h2>36. Minimum Withdrawal</h2>
    <p>The current minimum withdrawal threshold is &#8377;500 or such amount as may be configured by the Company from time to time. Partner cannot demand payout below the minimum threshold unless Company allows exception.</p>

    <h2>37. Payout Request</h2>
    <ol>
        <li>Partner may request withdrawal only when available balance is equal to or above minimum threshold.</li>
        <li>Partner must have approved status, signed agreement and valid KYC/bank/UPI details.</li>
        <li>Company may restrict duplicate pending payout requests.</li>
        <li>Payout may be processed via UPI, bank transfer, payment gateway or other lawful method.</li>
    </ol>

    <h2>38. Payout Status</h2>
    <table>
        <tr><th>Status</th><th>Meaning</th></tr>
        <tr><td>Requested</td><td>Partner has requested withdrawal.</td></tr>
        <tr><td>Processing</td><td>Company is verifying and processing payout.</td></tr>
        <tr><td>Paid</td><td>Payout marked paid with transaction reference.</td></tr>
        <tr><td>Failed</td><td>Payout attempt failed; amount may be retried or restored.</td></tr>
        <tr><td>Rejected</td><td>Payout request rejected due to policy, KYC, balance, fraud or other reasons.</td></tr>
    </table>

    <h2>39. Payout Timeline</h2>
    <p>The Company may process payouts periodically. No fixed payout date is guaranteed unless specifically announced. Bank holidays, technical failures, payment gateway issues, compliance review or manual verification may delay payout.</p>

    <h2>40. Balance Adjustment</h2>
    <p>Available balance may be adjusted for refunds, chargebacks, clawbacks, rejected commissions, negative adjustments, incorrect payouts, tax deductions or policy violations.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 10 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">TDS, Tax and Compliance</p>
        </div>
        <div class="doc-meta">Page 10</div>
    </div>

    <h2>41. Tax Responsibility</h2>
    <p>The Partner is responsible for understanding and complying with applicable tax laws, income reporting, PAN accuracy, tax return filing and any obligations arising from commission earnings.</p>

    <h2>42. TDS Deduction</h2>
    <p>The Company may deduct TDS or any other applicable tax from Partner payouts as required by law, Company policy, tax advisor recommendation, system settings or applicable thresholds.</p>

    <h2>43. TDS Calculation</h2>
    <p>Payout records may show gross amount, TDS percentage, TDS amount and net payable amount. Net payable shall generally be calculated as gross payout amount minus applicable TDS and other lawful deductions.</p>

    <h2>44. PAN Requirement</h2>
    <p>If PAN is missing, invalid, mismatched or not verified, payout may be held or higher tax deduction may apply as per applicable tax provisions and Company policy.</p>

    <h2>45. Tax Documents</h2>
    <p>The Company may provide payout records, transaction references or tax-related documents where applicable and technically available. The Partner may be required to consult a CA/tax professional for tax filing and compliance.</p>

    <div class="warning">
        <p><strong>Tax Disclaimer:</strong> Tax rates, thresholds and compliance requirements may change. The Partner agrees that the Company may update TDS settings without separate agreement signing where required for legal or compliance purposes.</p>
    </div>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 11 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Refunds, Chargebacks and Clawbacks</p>
        </div>
        <div class="doc-meta">Page 11</div>
    </div>

    <h2>46. Refund Impact</h2>
    <p>If a student payment is refunded, reversed, disputed, charged back, cancelled, failed, marked fraudulent or otherwise invalidated, the related commission may be rejected, reversed or clawed back.</p>

    <h2>47. Pending Commission</h2>
    <p>If commission is pending at the time of refund or chargeback, the Company may mark the commission as rejected and no payout shall be due.</p>

    <h2>48. Approved Commission</h2>
    <p>If commission was approved but not yet paid, the Company may deduct the commission from available balance or mark it as reversed/clawback.</p>

    <h2>49. Paid Commission</h2>
    <p>If commission has already been paid to the Partner and later the underlying payment is refunded or charged back, the Company may create a negative balance, deduct the amount from future commissions, hold payouts or demand recovery where legally permissible.</p>

    <h2>50. External Platform Refunds</h2>
    <p>Refunds through third-party platforms including payment gateways, banks, card networks, app stores or Google Play may be detected later. The Partner agrees that delayed refund detection may still result in later commission reversal.</p>

    <h2>51. No Dispute on System Records</h2>
    <p>The Company's payment records, gateway logs, app store verification, transaction references and internal audit trail shall be considered primary evidence for commission approval, rejection, payout or clawback decisions.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 12 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Fraud Prevention</p>
        </div>
        <div class="doc-meta">Page 12</div>
    </div>

    <h2>52. Fraud Prohibition</h2>
    <p>The Partner shall not engage in fraud, abuse, self-referral, fake registrations, misleading promotion, cookie stuffing, bot traffic, automated clicks, spam, impersonation, fake KYC, duplicate accounts, payment manipulation or any activity intended to improperly earn commission.</p>

    <h2>53. Self-Referral</h2>
    <p>The Partner shall not use their own referral code for self-purchase, family/device manipulation, duplicate mobile/email accounts, payment detail reuse or any arrangement intended to earn commission from their own purchase or controlled accounts.</p>

    <h2>54. Suspicious Signals</h2>
    <p>The Company may flag transactions or accounts based on IP address, device footprint, user agent, payment details, email/mobile similarity, repeated patterns, high click volume, low conversion rate, suspicious KYC, refund pattern, abuse reports or system risk scoring.</p>

    <h2>55. Consequences of Fraud</h2>
    <ol>
        <li>Commission may be held, rejected, reversed or clawed back.</li>
        <li>Payout may be frozen or cancelled.</li>
        <li>Partner account may be suspended or terminated.</li>
        <li>Referral code may be disabled.</li>
        <li>Legal action may be taken in serious cases.</li>
    </ol>

    <h2>56. Admin Review</h2>
    <p>The Company may place suspicious transactions under admin review. The Partner may be asked to provide clarification, proof of promotion source or additional verification.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 13 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Marketing Conduct</p>
        </div>
        <div class="doc-meta">Page 13</div>
    </div>

    <h2>57. Permitted Promotion</h2>
    <p>The Partner may promote Vertex Exam in a truthful, lawful and responsible manner using approved referral links, educational content, personal recommendations, social posts, community messages, videos or other permitted communication channels.</p>

    <h2>58. Prohibited Claims</h2>
    <p>The Partner shall not make false, exaggerated, misleading or unlawful claims including but not limited to:</p>
    <ul>
        <li>Guaranteed government job or exam selection.</li>
        <li>Official government affiliation or exam board endorsement.</li>
        <li>Guaranteed score improvement or rank.</li>
        <li>Fake reviews, fake testimonials or fabricated results.</li>
        <li>Misleading discounts, fake scarcity or hidden charges.</li>
        <li>Claims not authorised by Vertex Exam.</li>
    </ul>

    <h2>59. No Spam</h2>
    <p>The Partner shall not use spam, unsolicited bulk messaging, illegal scraping, unauthorised WhatsApp groups, DND-violating calls/SMS, bots, auto-DM tools or harassment-based marketing.</p>

    <h2>60. Brand-Safe Promotion</h2>
    <p>The Partner shall maintain brand-safe communication and shall not associate Vertex Exam with hate speech, adult content, gambling, illegal activities, fake news, political propaganda, religious hatred, abusive content, misleading exam rumours or unlawful promotion.</p>

    <h2>61. Company Right to Remove Material</h2>
    <p>The Company may ask the Partner to delete, correct or modify promotional material that is inaccurate, misleading, outdated, infringing, offensive or risky for the brand.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 14 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Student Data and Privacy</p>
        </div>
        <div class="doc-meta">Page 14</div>
    </div>

    <h2>62. Limited Student Visibility</h2>
    <p>The Partner dashboard may display limited and masked student information such as masked mobile number, masked email, name, status, plan, mock completion count, registration date, expiry date and last activity where available.</p>

    <h2>63. No Full PII Disclosure</h2>
    <p>The Partner shall not receive full student mobile numbers, full email IDs, passwords, payment details, personal documents or sensitive information through the Partner dashboard unless expressly authorised by law and Company policy.</p>

    <h2>64. No Misuse of Student Data</h2>
    <p>The Partner shall not scrape, copy, sell, share, export, store, misuse, reverse-engineer or attempt to identify masked student data. The Partner shall not contact students outside authorised Vertex Exam communication mechanisms unless the student independently provided contact details to the Partner.</p>

    <h2>65. Reminder Feature</h2>
    <p>If the Company provides a "Send Reminder" or similar feature, the message shall be sent through Vertex Exam systems subject to consent, communication rules and platform policy. The Partner shall not misuse reminder tools for spam or harassment.</p>

    <h2>66. Data Protection Duty</h2>
    <p>The Partner shall maintain confidentiality of any information accessed through the Partner dashboard and shall immediately notify the Company of suspected unauthorised access, data leak, account compromise or misuse.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 15 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Confidentiality</p>
        </div>
        <div class="doc-meta">Page 15</div>
    </div>

    <h2>67. Confidential Information</h2>
    <p>Confidential Information includes non-public business information, platform logic, pricing settings, commission rules, student data, payout records, internal reports, fraud flags, admin notes, technical systems, security mechanisms, unreleased features and any information marked or reasonably understood as confidential.</p>

    <h2>68. Confidentiality Obligation</h2>
    <p>The Partner shall not disclose, publish, misuse, sell, transfer, copy or exploit Confidential Information except as permitted for participation in the Partner Program.</p>

    <h2>69. Exceptions</h2>
    <p>Confidentiality obligations shall not apply to information that is publicly available without breach, independently known by the Partner without restriction, lawfully received from a third party, or required to be disclosed under applicable law.</p>

    <h2>70. Survival</h2>
    <p>Confidentiality obligations shall survive suspension, termination, rejection, expiry or deletion of the Partner account.</p>

    <h2>71. Injunctive Relief</h2>
    <p>The Partner acknowledges that unauthorised disclosure may cause irreparable harm to the Company, and the Company may seek injunctive, equitable or legal remedies in addition to other rights.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 16 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Intellectual Property and Brand Usage</p>
        </div>
        <div class="doc-meta">Page 16</div>
    </div>

    <h2>72. Ownership</h2>
    <p>All rights, title and interest in Vertex Exam name, logo, brand assets, website, app, platform, software, content, mock tests, questions, explanations, AI systems, UI design, documents, graphics, videos, trademarks and intellectual property remain owned by the Company or its licensors.</p>

    <h2>73. Limited License</h2>
    <p>The Company may grant the Partner a limited, revocable, non-exclusive, non-transferable permission to use approved brand materials solely for lawful promotion of Vertex Exam under this Agreement.</p>

    <h2>74. Restrictions</h2>
    <ol>
        <li>The Partner shall not modify logo or brand material in misleading ways.</li>
        <li>The Partner shall not register domain names, social handles, pages, channels or trademarks confusingly similar to Vertex Exam without approval.</li>
        <li>The Partner shall not claim ownership over Vertex Exam content or brand assets.</li>
        <li>The Partner shall not copy, reproduce, sell or distribute paid educational content without permission.</li>
    </ol>

    <h2>75. Takedown</h2>
    <p>The Company may require immediate removal of unauthorised or outdated promotional materials, brand misuse, misleading claims or infringing content.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 17 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Independent Contractor Relationship</p>
        </div>
        <div class="doc-meta">Page 17</div>
    </div>

    <h2>76. No Employment</h2>
    <p>The Partner is an independent participant and not an employee, worker, agent, officer, director, franchisee, legal representative or authorised signatory of Vertex Exam or Vertex Groups.</p>

    <h2>77. No Authority to Bind Company</h2>
    <p>The Partner shall not enter into contracts, collect payments, make promises, give guarantees, issue refunds, provide official commitments, represent government affiliation or bind the Company in any manner.</p>

    <h2>78. No Salary or Fixed Income</h2>
    <p>The Partner shall not be entitled to salary, fixed monthly income, employee benefits, provident fund, insurance, gratuity, leave benefits, reimbursements or any employment-related benefits.</p>

    <h2>79. Own Expenses</h2>
    <p>Unless expressly agreed in writing, the Partner shall bear their own promotion, internet, device, travel, content creation, marketing and operational expenses.</p>

    <h2>80. No Exclusivity</h2>
    <p>The Company may appoint multiple partners in the same city, district, state, channel, audience category or market. The Partner shall not claim territorial exclusivity unless separately agreed in writing.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 18 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Partner Account Security</p>
        </div>
        <div class="doc-meta">Page 18</div>
    </div>

    <h2>81. Login Credentials</h2>
    <p>The Partner is responsible for maintaining confidentiality of login credentials, OTPs, device access, email account, phone number and dashboard access.</p>

    <h2>82. Unauthorised Access</h2>
    <p>The Partner shall immediately notify the Company if there is suspected unauthorised access, mobile number recycling, email compromise, OTP misuse, stolen device, password leak or suspicious dashboard activity.</p>

    <h2>83. OTP Security</h2>
    <p>The Partner shall not share OTP with any person. Company representatives shall not ask for OTP except through official system verification screens. OTP verification logs may be used to prove Partner acceptance or action.</p>

    <h2>84. Device and IP Logs</h2>
    <p>The Company may log IP address, user agent, device details, browser information, login time, failed attempts and security events for fraud prevention, audit and account protection.</p>

    <h2>85. Account Restrictions</h2>
    <p>The Company may temporarily block login, require re-verification, force password reset, require email/mobile OTP, hold payouts or suspend account where security risk is detected.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 19 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Platform Availability and Technical Limitations</p>
        </div>
        <div class="doc-meta">Page 19</div>
    </div>

    <h2>86. Platform Availability</h2>
    <p>The Company will make reasonable efforts to keep the platform, dashboard, referral tracking and payment systems available. However, uninterrupted service is not guaranteed.</p>

    <h2>87. Technical Failures</h2>
    <p>The Company shall not be liable for temporary downtime, server errors, network issues, browser restrictions, third-party gateway downtime, app store delay, message delivery failure, OTP delivery failure, analytics mismatch, cookie deletion or device/browser limitations.</p>

    <h2>88. Maintenance</h2>
    <p>The Company may perform planned or emergency maintenance, upgrades, bug fixes, migrations, security patches or infrastructure changes without prior notice where necessary.</p>

    <h2>89. Dashboard Data</h2>
    <p>Dashboard numbers may be delayed, cached, recalculated, corrected or adjusted. Final payout and commission decisions shall be based on backend records, payment verification and admin approval.</p>

    <h2>90. Feature Changes</h2>
    <p>The Company may add, remove, modify or restrict dashboard features, referral features, reports, charts, filters, export functions, reminder tools and other partner tools at any time.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 20 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Compliance with Laws and Platform Policies</p>
        </div>
        <div class="doc-meta">Page 20</div>
    </div>

    <h2>91. Legal Compliance</h2>
    <p>The Partner shall comply with all applicable laws, rules, regulations, platform policies, tax laws, consumer protection rules, advertising standards, data protection obligations, anti-spam norms and communication guidelines.</p>

    <h2>92. Exam and Education Compliance</h2>
    <p>The Partner shall not misrepresent exam rules, eligibility, government notification, syllabus, recruitment process, result probability, admission guarantee, job guarantee or official affiliation.</p>

    <h2>93. Communication Compliance</h2>
    <p>The Partner shall not make unsolicited calls, SMS, WhatsApp messages, emails or community posts in violation of applicable rules, consent requirements, DND norms or platform policies.</p>

    <h2>94. Third-Party Platforms</h2>
    <p>The Partner shall comply with policies of YouTube, Instagram, Facebook, Telegram, WhatsApp, Google, app stores, payment platforms, hosting providers or any third-party channel used for promotion.</p>

    <h2>95. Responsibility for Content</h2>
    <p>The Partner is solely responsible for content created or posted by the Partner. The Company may request corrections or takedown but shall not be responsible for unauthorised Partner statements.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 21 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Suspension and Termination</p>
        </div>
        <div class="doc-meta">Page 21</div>
    </div>

    <h2>96. Suspension Rights</h2>
    <p>The Company may suspend the Partner account, referral tracking, commission approval or payout processing if there is suspected fraud, KYC issue, policy violation, refund abuse, misleading promotion, legal risk, account compromise or suspicious activity.</p>

    <h2>97. Termination by Company</h2>
    <p>The Company may terminate this Agreement and close or disable Partner access with or without notice if the Partner breaches this Agreement, violates law, damages brand reputation, commits fraud, submits fake KYC or engages in prohibited conduct.</p>

    <h2>98. Termination by Partner</h2>
    <p>The Partner may discontinue participation by notifying the Company through official support or dashboard mechanism. Pending payouts, reversals, tax obligations and confidentiality obligations may continue after termination.</p>

    <h2>99. Effect of Termination</h2>
    <ol>
        <li>Referral code/link may be disabled.</li>
        <li>New commissions may stop immediately.</li>
        <li>Pending commissions may be reviewed, approved, rejected or reversed.</li>
        <li>Payout may be withheld if fraud or compliance issue exists.</li>
        <li>Confidentiality, tax, refund, clawback and dispute clauses shall survive.</li>
    </ol>

    <h2>100. Reactivation</h2>
    <p>The Company may reactivate a suspended Partner at its discretion after review, additional KYC, written clarification, OTP verification or admin approval.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 22 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Limitation of Liability</p>
        </div>
        <div class="doc-meta">Page 22</div>
    </div>

    <h2>101. No Indirect Liability</h2>
    <p>To the maximum extent permitted by law, the Company shall not be liable for indirect, incidental, special, punitive, exemplary or consequential damages, including loss of profit, loss of opportunity, loss of data, reputational loss or business interruption arising out of the Partner Program.</p>

    <h2>102. Commission Limitation</h2>
    <p>The Company's liability for any Partner claim related to commission or payout shall not exceed the verified unpaid commission amount actually approved and payable to the Partner as per Company records.</p>

    <h2>103. No Liability for Third Parties</h2>
    <p>The Company shall not be liable for failures, delays, actions or policies of banks, payment gateways, app stores, telecom providers, email providers, hosting providers, social media platforms, messaging platforms or other third-party services.</p>

    <h2>104. No Student Outcome Guarantee</h2>
    <p>The Company does not guarantee exam success, job selection, marks, rank, admission, government employment or any specific outcome for students. The Partner shall not make such guarantees.</p>

    <h2>105. Platform Data Correction</h2>
    <p>The Company may correct erroneous dashboard balances, referral counts, commission amounts, payout entries or status records where technical, accounting, refund or reconciliation errors are found.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 23 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Indemnity</p>
        </div>
        <div class="doc-meta">Page 23</div>
    </div>

    <h2>106. Partner Indemnity</h2>
    <p>The Partner shall indemnify, defend and hold harmless Vertex Groups, Vertex Exam, its owner, team, contractors, service providers and affiliates from claims, losses, damages, penalties, costs, legal expenses and liabilities arising from:</p>
    <ul>
        <li>Partner's breach of this Agreement.</li>
        <li>False or misleading promotion.</li>
        <li>Unauthorised claims or guarantees.</li>
        <li>Fraud, fake registrations or self-referrals.</li>
        <li>Violation of law, platform policy or third-party rights.</li>
        <li>Misuse of student data or confidential information.</li>
        <li>Incorrect KYC, PAN, UPI or payout details.</li>
        <li>Unauthorised use of brand assets or content.</li>
    </ul>

    <h2>107. Cooperation</h2>
    <p>The Partner shall cooperate with the Company in investigating complaints, fraud alerts, legal notices, student disputes, payment disputes, platform policy reports and regulatory inquiries.</p>

    <h2>108. Company Remedies</h2>
    <p>The Company may recover losses by withholding payouts, adjusting future commissions, disabling referral code, suspending account or pursuing legal remedies where appropriate.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 24 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Notices and Communications</p>
        </div>
        <div class="doc-meta">Page 24</div>
    </div>

    <h2>109. Official Communication Channels</h2>
    <p>Company may communicate with the Partner through dashboard notifications, email, SMS, WhatsApp, phone call, support ticket, registered contact details or website notices.</p>

    <h2>110. Partner Contact Responsibility</h2>
    <p>The Partner shall keep email, mobile number, WhatsApp number, address, PAN, UPI and bank details updated. Failure to receive notice due to outdated information shall not invalidate the notice.</p>

    <h2>111. Support Contact</h2>
    <p>Official support email for Partner-related communication is <strong>support@vertexexam.in</strong>. Official contact number is <strong>8278282745</strong>, subject to availability and business hours.</p>

    <h2>112. Legal Notices</h2>
    <p>Legal notices may be sent by email, registered post, courier or other legally recognised mode to the last known details available with the Company or Partner.</p>

    <h2>113. Dashboard Notices</h2>
    <p>Dashboard-based alerts, status badges, hold reasons, rejection reasons, payout status and agreement prompts shall be considered valid system notices for operational purposes.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 25 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Electronic Signature and Evidence</p>
        </div>
        <div class="doc-meta">Page 25</div>
    </div>

    <h2>114. Electronic Acceptance</h2>
    <p>The Partner agrees that clicking acceptance checkbox, requesting OTP, entering OTP, pressing "Verify and Sign", and completing dashboard-based signing shall constitute electronic acceptance of this Agreement.</p>

    <h2>115. OTP Verification</h2>
    <p>OTP verification using the Partner's registered mobile/email shall be treated as identity confirmation and acceptance of Agreement terms, subject to system logs and audit trail.</p>

    <h2>116. Electronic Records</h2>
    <p>The Partner agrees that electronic records, server logs, IP address, user agent, timestamps, OTP verification records, canonical HTML hash, PDF file hash, agreement version and dashboard activity logs may be used as evidence of consent, acceptance and performance under this Agreement.</p>

    <h2>117. Agreement Hash</h2>
    <p>The Company may generate a SHA-256 canonical HTML hash and a separate final PDF file hash to support integrity verification and audit.</p>

    <h2>118. No Physical Signature Required</h2>
    <p>Unless specifically requested by the Company, no physical signature is required for this Agreement. The electronic signing process shall be sufficient for Partner dashboard activation and operational purposes.</p>

    <h2>119. Consent to Digital Storage</h2>
    <p>The Partner consents to digital storage of this Agreement, signing logs, KYC records, payout records, tax records and audit trail for legal, compliance, operational and dispute-resolution purposes.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 26 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Agreement Updates and Versioning</p>
        </div>
        <div class="doc-meta">Page 26</div>
    </div>

    <h2>120. Updates to Agreement</h2>
    <p>The Company may update this Agreement due to legal changes, tax changes, business policy changes, pricing changes, fraud prevention requirements, platform changes, payout changes or operational needs.</p>

    <h2>121. Version Control</h2>
    <p>Each Agreement version shall be identified by a version number. The Partner dashboard may display current signed version and latest applicable version.</p>

    <h2>122. Re-Signing Requirement</h2>
    <p>If the Company requires acceptance of a new Agreement version, the Partner may be required to sign the updated version through OTP before accessing full dashboard features, referral tools or payouts.</p>

    <h2>123. Continued Use</h2>
    <p>Continued participation in the Partner Program after update may constitute acceptance where permitted by platform rules. However, where Company mandates OTP re-signing, the Partner must complete re-signing to continue.</p>

    <h2>124. Old Records</h2>
    <p>Previous signed Agreement PDFs and logs may be retained for legal, audit and compliance purposes. New version acceptance shall not automatically delete old versions.</p>

    <h2>125. Rejection of Update</h2>
    <p>If the Partner does not agree to updated terms, the Partner may discontinue participation. Pending payout and commission matters shall be handled as per applicable prior/current policy and Company records.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 27 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Record Retention and Account Deletion</p>
        </div>
        <div class="doc-meta">Page 27</div>
    </div>

    <h2>126. Retention of Records</h2>
    <p>The Company may retain Partner records including KYC, Agreement PDFs, payout records, tax records, audit logs, fraud review notes, commission records and communication logs for legal, tax, audit, compliance, accounting and dispute resolution purposes.</p>

    <h2>127. Deletion Request</h2>
    <p>The Partner may request account deletion or erasure through official support or dashboard where available. The Company may process such request subject to legal, tax, audit, fraud, payment and compliance retention requirements.</p>

    <h2>128. Anonymisation</h2>
    <p>Where full deletion is not legally or operationally possible, the Company may anonymise or restrict access to non-essential personal fields while retaining required legal and financial records.</p>

    <h2>129. KYC Purge</h2>
    <p>KYC documents may be deleted or retained based on applicable law, Company retention policy, pending disputes, payout/tax requirements, fraud investigation or legal advice.</p>

    <h2>130. Survival of Legal Records</h2>
    <p>Signed Agreements, payout records, tax records, refund/clawback records and fraud/audit records may survive account deletion to protect legal rights and comply with obligations.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 28 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Dispute Resolution and Governing Law</p>
        </div>
        <div class="doc-meta">Page 28</div>
    </div>

    <h2>131. Internal Resolution</h2>
    <p>Before initiating legal proceedings, the Partner shall first contact the Company at <strong>support@vertexexam.in</strong> with relevant details, Partner UID, transaction reference, screenshots and explanation of dispute.</p>

    <h2>132. Company Review</h2>
    <p>The Company may review dashboard records, payment records, referral logs, audit logs, KYC records, communication history and admin notes to resolve disputes.</p>

    <h2>133. Governing Law</h2>
    <p>This Agreement shall be governed by and interpreted in accordance with the laws of India.</p>

    <h2>134. Jurisdiction</h2>
    <p>Subject to applicable law, courts and competent authorities having jurisdiction over the Company's business location in Haryana, India shall have jurisdiction over disputes arising out of this Agreement. The Company may update jurisdiction details in future versions based on registered business records.</p>

    <h2>135. Limitation Period for Claims</h2>
    <p>Any claim regarding commission, payout, referral attribution or dashboard mismatch should be raised within 30 days from the relevant transaction/status display, failing which Company records may be treated as final, subject to applicable law.</p>

    <h2>136. Good Faith</h2>
    <p>Both parties shall attempt to resolve operational issues in good faith before escalation.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 29 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">General Clauses</p>
        </div>
        <div class="doc-meta">Page 29</div>
    </div>

    <h2>137. Entire Agreement</h2>
    <p>This Agreement, along with platform policies, dashboard rules, payout settings, privacy notices and accepted updates, constitutes the understanding between the parties regarding the Partner Program.</p>

    <h2>138. Severability</h2>
    <p>If any provision of this Agreement is held invalid or unenforceable, the remaining provisions shall continue in full force to the maximum extent permitted by law.</p>

    <h2>139. Waiver</h2>
    <p>Failure by the Company to enforce any provision shall not constitute waiver of future enforcement.</p>

    <h2>140. Assignment</h2>
    <p>The Partner shall not assign, transfer, sell or delegate rights or obligations under this Agreement without prior written approval. The Company may assign or transfer this Agreement in connection with business restructuring, transfer, merger, acquisition or platform operation.</p>

    <h2>141. Force Majeure</h2>
    <p>The Company shall not be liable for failure or delay caused by events beyond reasonable control including natural disaster, internet failure, server outage, cyberattack, government action, legal restriction, payment gateway failure, bank issue, app store issue, strike, epidemic or other force majeure events.</p>

    <h2>142. Language</h2>
    <p>This Agreement is drafted in English for legal clarity. The Company may provide Hindi/Hinglish explanation for user convenience. In case of conflict, the English version shall prevail unless otherwise decided by the Company.</p>

    <h2>143. Acceptance of Risk</h2>
    <p>The Partner understands that earnings depend on genuine student conversions, successful payments, continued compliance and Company policies. Past earnings do not guarantee future earnings.</p>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

<!-- PAGE 30 -->
<section class="page">
    <div class="brand-header">
        <div>
            <p class="brand-title">Vertex Exam Partner Agreement</p>
            <p class="brand-subtitle">Declaration, Consent and Digital Signature</p>
        </div>
        <div class="doc-meta">Page 30</div>
    </div>

    <h2>144. Partner Declaration</h2>
    <p>By verifying OTP and signing electronically, the Partner confirms that:</p>
    <ol>
        <li>The Partner has read, understood and accepted this Agreement.</li>
        <li>The Partner's KYC, PAN, UPI, bank and contact details are true and accurate.</li>
        <li>The Partner shall comply with all promotional, tax, data protection, fraud prevention and payout rules.</li>
        <li>The Partner shall not misuse student data or make misleading claims.</li>
        <li>The Partner understands that commissions are subject to eligibility, approval, refund, clawback, TDS and policy compliance.</li>
        <li>The Partner agrees to electronic signing, electronic records, OTP logs, IP logs, canonical HTML hash, PDF file hash and digital storage.</li>
    </ol>

    <h2>145. Company Declaration</h2>
    <p>Vertex Groups, operating under the brand name Vertex Exam, agrees to provide the Partner dashboard and referral program access subject to this Agreement, platform availability, approval status, technical feasibility and Company policies.</p>

    <div class="grid-2">
        <div class="signature-box">
            <p class="bold">For Partner</p>
            <p>Name: {{ $partnerName }}</p>
            <p>Partner UID: {{ $partnerUid }}</p>
            <p>Referral Code: {{ $referralCode }}</p>
            <p>Masked Mobile: {{ $maskedMobile }}</p>
            <p>Masked Email: {{ $maskedEmail }}</p>
            <p>Masked PAN: {{ $maskedPan }}</p>
            <p>Signed Electronically By OTP Verification</p>
            <p>Signed At: {{ $signedAt }} IST</p>
        </div>

        <div class="signature-box">
            <p class="bold">For Vertex Groups / Vertex Exam</p>
            <p>Business Name: Vertex Groups</p>
            <p>Brand Name: Vertex Exam</p>
            <p>Website: vertexexam.in</p>
            <p>Business Owner: Harish Yadav</p>
            <p>Support: support@vertexexam.in</p>
            <p>Contact: 8278282745</p>
            <p>System Generated Agreement</p>
            <p>Version: {{ $agreementVersion }}</p>
        </div>
    </div>

    <h2>146. Digital Signing Metadata</h2>
    <table>
        <tr><th>Agreement Version</th><td>{{ $agreementVersion }}</td></tr>
        <tr><th>Canonical HTML Hash</th><td>{{ $agreementHash }}</td></tr>
        <tr><th>PDF File Hash</th><td>{{ $pdfFileHash }}</td></tr>
        <tr><th>OTP Verified</th><td>Yes</td></tr>
        <tr><th>Signed Date/Time</th><td>{{ $signedAt }} IST</td></tr>
        <tr><th>IP Address</th><td>{{ $ipAddress }}</td></tr>
        <tr><th>User Agent</th><td>{{ $userAgent }}</td></tr>
        <tr><th>Partner UID</th><td>{{ $partnerUid }}</td></tr>
        <tr><th>Referral Code</th><td>{{ $referralCode }}</td></tr>
    </table>

    <div class="warning">
        <p><strong>Final Confirmation:</strong> This document has been generated electronically after OTP verification. The Partner agrees that the electronic record, signing metadata, canonical HTML hash and PDF file hash may be used for verification, audit, compliance and dispute resolution.</p>
    </div>

    <div class="footer">
        Vertex Exam Partner Agreement | UID: {{ $partnerUid }} | Code: {{ $referralCode }} | OTP Verified | Signed: {{ $signedAt }} IST | IP: {{ $ipAddress }} | Version: {{ $agreementVersion }} | Canonical Hash: {{ $agreementHash }} | PDF Hash: {{ $pdfFileHash }}
    </div>
</section>

</body>
</html>
