<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->unsignedInteger('downvotes_count')->default(0)->after('upvotes_count');
        });

        Schema::table('doubt_replies', function (Blueprint $table) {
            $table->unsignedInteger('downvotes_count')->default(0)->after('upvotes_count');
        });

        Schema::table('community_upvotes', function (Blueprint $table) {
            $table->string('vote_type', 16)->default('upvote')->after('upvoteable_id');
        });

        DB::table('community_upvotes')->update(['vote_type' => 'upvote']);
    }

    public function down(): void
    {
        Schema::table('community_upvotes', function (Blueprint $table) {
            $table->dropColumn('vote_type');
        });

        Schema::table('doubt_replies', function (Blueprint $table) {
            $table->dropColumn('downvotes_count');
        });

        Schema::table('doubts', function (Blueprint $table) {
            $table->dropColumn('downvotes_count');
        });
    }
};
