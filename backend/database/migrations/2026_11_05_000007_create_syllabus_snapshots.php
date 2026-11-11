<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('exam_syllabus_versions',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->unsignedInteger('version');$t->string('state',16)->default('published');
            $t->char('snapshot_sha256',64);$t->longText('snapshot_json');
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at');$t->timestamps();
            $t->unique(['exam_id','version']);$t->index(['exam_id','state']);
        });
        Schema::create('exam_syllabus_version_items',function(Blueprint $t):void {
            $t->id();$t->foreignId('syllabus_version_id')->constrained('exam_syllabus_versions')->cascadeOnDelete();
            $t->string('node_type',20);$t->unsignedBigInteger('source_id');
            $t->unsignedBigInteger('parent_source_id')->nullable();
            $t->string('code',80);$t->string('name_en',160);$t->string('name_hi',160);
            $t->unsignedSmallInteger('weight_bps');$t->json('policy')->nullable();
            $t->unsignedInteger('sort_order')->default(0);$t->timestamps();
            $t->unique(['syllabus_version_id','node_type','source_id'],'unique_version_node');
        });
        Schema::table('user_exam_preferences',function(Blueprint $t):void {
            $t->foreignId('exam_id')->nullable()->after('exam_slug')->constrained('exams')->nullOnDelete();
        });
    }
    public function down():void {
        Schema::table('user_exam_preferences',function(Blueprint $t):void {$t->dropConstrainedForeignId('exam_id');});
        Schema::dropIfExists('exam_syllabus_version_items');Schema::dropIfExists('exam_syllabus_versions');
    }
};
