<?php
return [
 'operator_hash'=>env('VC_OPERATOR_SHA256',''),
 'allow_legacy_operator'=>env('VC_ALLOW_LEGACY_OPERATOR',false),
 'provider_timezone'=>env('VC_PROVIDER_TIMEZONE','Asia/Kolkata'),
 'webhook_secret'=>env('VC_WEBHOOK_SECRET',''), 'live_send'=>env('VC_LIVE_SEND',false),
];
