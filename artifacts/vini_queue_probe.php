<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$payload = [
    'queue_default' => config('queue.default'),
    'broadcast_connection' => config('broadcasting.default'),
    'latest_vini_jobs' => App\Models\ViniChatJob::query()
        ->latest('created_at')
        ->take(10)
        ->get(['id', 'status', 'created_at', 'request_id', 'session_id'])
        ->toArray(),
];

echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
