<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['weakness_engine_versions', 'practice_rule_versions', 'recovery_rule_versions'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->unsignedInteger('revision')->default(1)->after('status');
            });
        }
    }

    public function down(): void
    {
        foreach (['weakness_engine_versions', 'practice_rule_versions', 'recovery_rule_versions'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->dropColumn('revision');
            });
        }
    }
};
