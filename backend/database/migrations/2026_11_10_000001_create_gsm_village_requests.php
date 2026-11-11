<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('gsm_village_requests',function(Blueprint $t){
            $t->id();
            $t->foreignId('district_id')->constrained('gsm_districts')->restrictOnDelete();
            $t->foreignId('block_id')->constrained('gsm_blocks')->restrictOnDelete();
            $t->foreignId('village_group_id')->constrained('gsm_village_groups')->restrictOnDelete();
            $t->foreignId('village_id')->constrained('gsm_villages')->restrictOnDelete();
            $t->uuid('contribution_id')->unique();
            $t->foreign('contribution_id')->references('id')->on('gsm_contributions')->restrictOnDelete();
            $t->string('proposed_name',160);
            $t->string('normalized_key',64);
            $t->string('status',32)->default('pending_payment')->index();
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note',500)->nullable();
            $t->timestamps();
            $t->index(['block_id','normalized_key']);
            $t->index(['district_id','status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gsm_village_requests');
    }
};
