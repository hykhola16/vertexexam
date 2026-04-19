<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->string('post_type', 24)->default('doubt')->after('description');
            $table->boolean('is_admin_post')->default(false)->after('post_type');
            $table->string('pin_slot', 24)->nullable()->after('is_admin_post');
            $table->boolean('is_hidden')->default(false)->after('pin_slot');

            $table->index(['pin_slot', 'created_at']);
            $table->index(['is_admin_post', 'post_type']);
            $table->index(['is_hidden', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->dropIndex(['pin_slot', 'created_at']);
            $table->dropIndex(['is_admin_post', 'post_type']);
            $table->dropIndex(['is_hidden', 'created_at']);

            $table->dropColumn([
                'post_type',
                'is_admin_post',
                'pin_slot',
                'is_hidden',
            ]);
        });
    }
};
