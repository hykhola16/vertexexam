<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('exams', function(Blueprint $t):void {
            $t->id();
            $t->string('slug',80)->unique();
            $t->string('name_en',160); $t->string('name_hi',160);
            $t->text('description_en')->nullable(); $t->text('description_hi')->nullable();
            $t->string('scope',40)->default('state'); $t->string('state_code',12)->nullable();
            $t->string('status',20)->default('draft')->index();
            $t->unsignedBigInteger('published_syllabus_version_id')->nullable();
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('sort_order')->default(0); $t->timestamps();
        });
        Schema::create('subject_catalog',function(Blueprint $t):void {
            $t->id();$t->string('code',80)->unique();$t->string('name_en',160);$t->string('name_hi',160);
            $t->timestamps();
        });
        Schema::create('exam_subjects',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->foreignId('catalog_subject_id')->nullable()->constrained('subject_catalog')->nullOnDelete();
            $t->string('code',80);$t->string('name_en',160);$t->string('name_hi',160);
            $t->unsignedSmallInteger('weight_bps')->default(0);
            // Every exam's Mathematics can have its OWN difficulty mix and expected timing.
            $t->unsignedTinyInteger('easy_pct')->default(0);
            $t->unsignedTinyInteger('medium_pct')->default(0);
            $t->unsignedTinyInteger('hard_pct')->default(0);
            $t->unsignedSmallInteger('expected_time_seconds')->nullable();
            $t->boolean('is_active')->default(true);$t->unsignedInteger('sort_order')->default(0);
            $t->unsignedInteger('revision')->default(1);$t->timestamps();
            $t->unique(['exam_id','code']);$t->unique(['id','exam_id']);
        });
        Schema::create('exam_master_topics',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->unsignedBigInteger('exam_subject_id');
            $t->foreign(['exam_subject_id','exam_id'])->references(['id','exam_id'])->on('exam_subjects')->cascadeOnDelete();
            $t->string('code',80);$t->string('name_en',160);$t->string('name_hi',160);
            $t->unsignedSmallInteger('weight_bps')->default(0);
            $t->boolean('is_active')->default(true);$t->unsignedInteger('sort_order')->default(0);
            $t->unsignedInteger('revision')->default(1);$t->timestamps();
            $t->unique(['exam_subject_id','code']);$t->unique(['id','exam_id','exam_subject_id']);
        });
        Schema::create('exam_category_topics',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->unsignedBigInteger('exam_subject_id');$t->unsignedBigInteger('master_topic_id');
            $t->foreign(['master_topic_id','exam_id','exam_subject_id'],'fk_exam_category_parent')
                ->references(['id','exam_id','exam_subject_id'])->on('exam_master_topics')->cascadeOnDelete();
            $t->string('code',80);$t->string('name_en',160);$t->string('name_hi',160);
            $t->unsignedSmallInteger('weight_bps')->default(0);
            $t->boolean('is_active')->default(true);$t->unsignedInteger('sort_order')->default(0);
            $t->unsignedInteger('revision')->default(1);$t->timestamps();
            $t->unique(['master_topic_id','code']);$t->unique(['id','exam_id','exam_subject_id']);
        });
        Schema::create('exam_micro_concepts',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->unsignedBigInteger('exam_subject_id');$t->unsignedBigInteger('category_topic_id');
            $t->foreign(['category_topic_id','exam_id','exam_subject_id'],'fk_exam_micro_category')
                ->references(['id','exam_id','exam_subject_id'])->on('exam_category_topics')->cascadeOnDelete();
            $t->string('code',80);$t->string('name_en',160);$t->string('name_hi',160);
            $t->unsignedSmallInteger('weight_bps')->default(0);
            $t->boolean('is_active')->default(true);$t->unsignedInteger('sort_order')->default(0);
            $t->unsignedInteger('revision')->default(1);$t->timestamps();
            $t->unique(['category_topic_id','code']);$t->unique(['id','exam_id']);
        });
        Schema::create('exam_concept_prerequisites',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $t->unsignedBigInteger('concept_id');$t->unsignedBigInteger('prerequisite_concept_id');
            // Composite FKs make cross-exam prerequisite links impossible at database level.
            $t->foreign(['concept_id','exam_id'])->references(['id','exam_id'])->on('exam_micro_concepts')->cascadeOnDelete();
            $t->foreign(['prerequisite_concept_id','exam_id'],'fk_exam_concept_prerequisite')->references(['id','exam_id'])->on('exam_micro_concepts')->cascadeOnDelete();
            $t->unique(['exam_id','concept_id','prerequisite_concept_id'],'exam_prerequisite_unique');
            $t->timestamps();
        });
    }
    public function down(): void {
        foreach(['exam_concept_prerequisites','exam_micro_concepts','exam_category_topics','exam_master_topics','exam_subjects','subject_catalog','exams'] as $table) Schema::dropIfExists($table);
    }
};
