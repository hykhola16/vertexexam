<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Services\StudentDashboardService;
use Illuminate\Support\Facades\DB;

$user = User::query()->where('email', 'premium@vertexexam.ai')->firstOrFail();
$queries = [];
DB::listen(function ($query) use (&$queries) {
    $queries[] = [
        'sql' => $query->sql,
        'time' => round($query->time, 2),
    ];
});

$service = app(StudentDashboardService::class);
$start = microtime(true);
$payload = $service->bootstrap($user);
$elapsed = round((microtime(true) - $start) * 1000, 2);
$size = strlen(json_encode($payload) ?: '');
usort($queries, fn($a, $b) => $b['time'] <=> $a['time']);
echo json_encode([
  'bootstrap_ms' => $elapsed,
  'payload_bytes' => $size,
  'query_count' => count($queries),
  'top_queries' => array_slice($queries, 0, 12),
], JSON_PRETTY_PRINT);
