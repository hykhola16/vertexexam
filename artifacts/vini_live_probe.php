<?php

declare(strict_types=1);

use App\Services\Vini\ViniGeminiService;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

try {
    /** @var ViniGeminiService $service */
    $service = $app->make(ViniGeminiService::class);
    $result = $service->ask('Reply with short valid JSON saying hello to a student.', [
        'grounding' => false,
        'timeout' => 15,
    ]);

    echo json_encode([
        'ok' => true,
        'result' => $result,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (\Throwable $e) {
    echo json_encode([
        'ok' => false,
        'error' => get_class($e),
        'message' => $e->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(1);
}
