<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$tables = [
  'taxonomy_mock_attempts',
  'taxonomy_mock_attempt_answers',
  'taxonomy_practice_sessions',
  'taxonomy_practice_session_questions',
  'taxonomy_mocks',
  'app_notifications',
  'system_settings',
  'wallet_transactions',
  'referrals',
  'referral_rewards',
  'taxonomy_questions',
  'taxonomy_category_topics',
  'taxonomy_master_topics',
  'taxonomy_subjects'
];
$out = [];
foreach ($tables as $table) {
  $out[$table] = array_map(fn($row) => [
    'key_name' => $row->Key_name,
    'column_name' => $row->Column_name,
    'non_unique' => $row->Non_unique,
  ], DB::select("SHOW INDEX FROM {$table}"));
}
echo json_encode($out, JSON_PRETTY_PRINT);
