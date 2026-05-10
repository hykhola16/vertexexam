<?php

declare(strict_types=1);

use App\Services\PlatformSettingsService;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$platform = $app->make(PlatformSettingsService::class);

$payload = [
    'config_enabled' => config('vini.gemini.enabled'),
    'config_key_present' => filled(config('vini.gemini.api_key')),
    'config_model' => config('vini.gemini.model'),
    'config_endpoint' => config('vini.gemini.endpoint'),
    'platform_enabled' => $platform->get('vini.gemini.enabled'),
    'platform_model' => $platform->get('vini.gemini_model'),
    'platform_key_present' => filled($platform->get('vini.gemini_api_key')),
];

echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
