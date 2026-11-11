<?php
return [
    'otp_expiry_seconds'=>600,
    'otp_cooldown_seconds'=>30,
    'phone_cooldown_seconds'=>120,
    'otp_wrong_attempts'=>5,
    'otp_daily_send_limit'=>12,
    'reset_grant_expiry_seconds'=>300,
    'token_expiry_days'=>30,
    'max_active_sessions'=>10,
    'send_queue'=>'otp',
    'terms_version'=>env('TERMS_VERSION','2026-11'),
    // No unverified-email fallback: possession of an email must not prove phone ownership.
    'verified_email_fallback'=>(bool)env('WHATSAPP_EMAIL_FALLBACK',false),
];
