<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\User;
use App\Services\StudentDashboardService;
use Illuminate\Support\Facades\DB;

$user = User::query()->where('email', 'premium@vertexexam.ai')->firstOrFail();
$groups = [];
DB::listen(function ($query) use (&$groups) {
    $sql = preg_replace('/\s+/', ' ', trim($query->sql));
    $sql = preg_replace('/\b\d+\b/', '?', $sql);
    if (!isset($groups[$sql])) {
        $groups[$sql] = ['count' => 0, 'total_ms' => 0.0, 'sample' => $query->sql];
    }
    $groups[$sql]['count']++;
    $groups[$sql]['total_ms'] += (float) $query->time;
});
app(StudentDashboardService::class)->bootstrap($user);
$rows = [];
foreach ($groups as $normalized => $meta) {
    $rows[] = [
        'count' => $meta['count'],
        'total_ms' => round($meta['total_ms'], 2),
        'sample' => $meta['sample'],
    ];
}
usort($rows, fn($a, $b) => [$b['count'], $b['total_ms']] <=> [$a['count'], $a['total_ms']]);
echo json_encode(array_slice($rows, 0, 20), JSON_PRETTY_PRINT);
