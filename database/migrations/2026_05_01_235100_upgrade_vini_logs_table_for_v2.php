<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vini_logs')) {
            return;
        }

        Schema::table('vini_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('vini_logs', 'session_id')) {
                $table->string('session_id')->nullable()->after('exam_id')->index();
            }

            if (! Schema::hasColumn('vini_logs', 'request_id')) {
                $table->string('request_id', 64)->nullable()->after('session_id');
                $table->unique('request_id', 'vini_logs_request_id_unique');
            }

            if (! Schema::hasColumn('vini_logs', 'raw_query_hash')) {
                $table->string('raw_query_hash', 64)->nullable()->after('message_hash')->index();
            }

            if (! Schema::hasColumn('vini_logs', 'classified_intent')) {
                $table->string('classified_intent', 50)->nullable()->after('classification');
            }

            if (! Schema::hasColumn('vini_logs', 'grounding_used')) {
                $table->boolean('grounding_used')->default(false)->after('source_layer');
            }

            if (! Schema::hasColumn('vini_logs', 'credits_used')) {
                $table->unsignedTinyInteger('credits_used')->default(0)->after('credits_charged');
            }

            if (! Schema::hasColumn('vini_logs', 'confidence')) {
                $table->string('confidence', 20)->nullable()->after('credits_used');
            }

            if (! Schema::hasColumn('vini_logs', 'answer_basis')) {
                $table->string('answer_basis', 50)->nullable()->after('confidence');
            }

            if (! Schema::hasColumn('vini_logs', 'classifier_miss')) {
                $table->boolean('classifier_miss')->default(false)->after('answer_basis');
            }

            if (! Schema::hasColumn('vini_logs', 'free_clarification_used')) {
                $table->boolean('free_clarification_used')->default(false)->after('classifier_miss');
            }

            if (! Schema::hasColumn('vini_logs', 'needs_review')) {
                $table->boolean('needs_review')->default(false)->after('free_clarification_used');
            }

            if (! Schema::hasColumn('vini_logs', 'processing_time_ms')) {
                $table->unsignedInteger('processing_time_ms')->nullable()->after('needs_review');
            }

            if (! Schema::hasColumn('vini_logs', 'error_code')) {
                $table->string('error_code')->nullable()->after('processing_time_ms');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('vini_logs')) {
            return;
        }

        Schema::table('vini_logs', function (Blueprint $table) {
            foreach ([
                'session_id',
                'request_id',
                'raw_query_hash',
                'classified_intent',
                'grounding_used',
                'credits_used',
                'confidence',
                'answer_basis',
                'classifier_miss',
                'free_clarification_used',
                'needs_review',
                'processing_time_ms',
                'error_code',
            ] as $column) {
                if (Schema::hasColumn('vini_logs', $column)) {
                    if ($column === 'request_id') {
                        $table->dropUnique('vini_logs_request_id_unique');
                    }

                    $table->dropColumn($column);
                }
            }
        });
    }
};
