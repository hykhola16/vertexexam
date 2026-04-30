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
  'taxonomy_questions',
  'taxonomy_category_topics',
  'taxonomy_master_topics',
  'taxonomy_subjects',
  'taxonomy_revision_items',
  'taxonomy_user_category_global_weaknesses',
  'referrals',
  'referral_rewards'
];
$out = [];
foreach ($tables as $table) {
  $out[$table] = array_map(fn($row) => [
    'field' => $row->Field,
    'type' => $row->Type,
    'key' => $row->Key,
  ], DB::select("SHOW COLUMNS FROM {$table}"));
}
echo json_encode($out, JSON_PRETTY_PRINT);
