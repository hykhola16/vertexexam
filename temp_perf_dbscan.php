<?php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$users = DB::table('users')->select('id','email','name','plan_type')->limit(20)->get();
$tables = DB::select('SHOW TABLES');
echo json_encode(['users' => $users, 'tables' => $tables], JSON_PRETTY_PRINT);
