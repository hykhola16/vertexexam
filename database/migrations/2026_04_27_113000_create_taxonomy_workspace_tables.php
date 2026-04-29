<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxonomy_exams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('taxonomy_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_exam_id')->constrained('taxonomy_exams')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['taxonomy_exam_id', 'slug']);
        });

        Schema::create('taxonomy_master_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_subject_id')->constrained('taxonomy_subjects')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['taxonomy_subject_id', 'slug']);
        });

        Schema::create('taxonomy_category_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_master_topic_id')->constrained('taxonomy_master_topics')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->longText('pattern_description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_uc')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('taxonomy_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_category_topic_id')->constrained('taxonomy_category_topics')->cascadeOnDelete();
            $table->string('question_uid')->nullable()->unique();
            $table->longText('question_text');
            $table->string('language')->default('english');
            $table->string('difficulty')->nullable();
            $table->string('source_name')->nullable();
            $table->json('payload')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();

        $examId = DB::table('taxonomy_exams')->insertGetId([
            'name' => 'HSSC GROUP D',
            'slug' => 'hssc-group-d',
            'description' => 'Separate taxonomy workspace for the new student-specific hierarchy.',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $subjectId = DB::table('taxonomy_subjects')->insertGetId([
            'taxonomy_exam_id' => $examId,
            'name' => 'English',
            'slug' => 'english',
            'description' => 'Initial subject tree extracted from Category Rule Book.',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $grammarMasterId = DB::table('taxonomy_master_topics')->insertGetId([
            'taxonomy_subject_id' => $subjectId,
            'name' => 'English Grammar',
            'slug' => 'english-grammar',
            'description' => 'Grammar-focused category tree for HSSC Group D English.',
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $vocabMasterId = DB::table('taxonomy_master_topics')->insertGetId([
            'taxonomy_subject_id' => $subjectId,
            'name' => 'English Vocabulary',
            'slug' => 'english-vocabulary',
            'description' => 'Vocabulary-focused category tree for HSSC Group D English.',
            'sort_order' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $categories = [
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'Spot the Error',
                'slug' => 'english-grammar-spot-error',
                'description' => 'Questions that ask the learner to identify the grammatical error in a sentence.',
                'pattern_description' => 'Detect the part of a sentence that breaks grammar rules such as subject-verb agreement, tense, article, preposition, or pronoun usage.',
                'sort_order' => 1,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'Fill in the Blanks (Grammar)',
                'slug' => 'english-grammar-fill-blanks-grammar',
                'description' => 'Grammar-led blank filling where structure decides the answer.',
                'pattern_description' => 'Used when the blank demands a grammatical form like tense, preposition, article, conjunction, or helper verb rather than vocabulary choice.',
                'sort_order' => 2,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'Sentence Improvement',
                'slug' => 'english-grammar-sentence-improvement',
                'description' => 'Questions that require selecting the best grammatical replacement for an underlined part.',
                'pattern_description' => 'Choose the improved form of an underlined phrase or clause when grammar or usage needs correction.',
                'sort_order' => 3,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'Active / Passive Voice',
                'slug' => 'english-grammar-active-passive',
                'description' => 'Questions on converting between active and passive voice.',
                'pattern_description' => 'Transform sentences correctly across tense and voice while preserving subject-object logic and auxiliary structure.',
                'sort_order' => 4,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'Direct / Indirect Speech',
                'slug' => 'english-grammar-direct-indirect',
                'description' => 'Questions on narration and reported speech transformation.',
                'pattern_description' => 'Convert direct speech to indirect speech using tense backshift, pronoun changes, time/place changes, and narration rules.',
                'sort_order' => 5,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'Sentence Rearrangement',
                'slug' => 'english-grammar-sentence-rearrangement',
                'description' => 'Jumbled sentence ordering and parajumble style sequencing.',
                'pattern_description' => 'Arrange multiple sentences into a coherent order using connectors, pronouns, and logical progression.',
                'sort_order' => 6,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'Tenses & Verb Forms',
                'slug' => 'english-grammar-tenses',
                'description' => 'Direct tense and verb-form testing.',
                'pattern_description' => 'Answer depends mainly on tense logic, verb form, sequence of tenses, or time markers in the sentence.',
                'sort_order' => 7,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $grammarMasterId,
                'name' => 'UC_English Grammar',
                'slug' => 'english-grammar-uc',
                'description' => 'Safety-net bucket for grammar questions that do not fit the defined patterns.',
                'pattern_description' => 'Use for grammar-based questions that remain outside the established categories, including rare punctuation or hybrid grammar cases.',
                'sort_order' => 8,
                'is_uc' => true,
            ],
            [
                'taxonomy_master_topic_id' => $vocabMasterId,
                'name' => 'Synonyms and Antonyms',
                'slug' => 'english-vocab-synonyms-antonyms',
                'description' => 'Questions that ask for a word of same or opposite meaning to the given word, whether standalone or in a sentence.',
                'pattern_description' => "Core Pattern: A target word (sometimes highlighted in a sentence) is given; the solver selects the correct synonym or antonym from the options.\nCommon Variations:\n– Standalone word without context.\n– Word embedded in a sentence (bolded / underlined).\n– Formal / informal synonyms or antonyms.\nExclusions:\n– Idioms / Phrases / One-word substitution -> english-vocab-idioms-oneword\n– Spelling -> english-vocab-spelling",
                'sort_order' => 1,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $vocabMasterId,
                'name' => 'Spellings / Detecting Misspelt Words',
                'slug' => 'english-vocab-spelling',
                'description' => 'Questions where the solver must identify the correctly spelt word or the mis-spelt word among options.',
                'pattern_description' => "Core Pattern: Four words are given; one has a spelling mistake (or one is correctly spelt). The solver locates the error based on standard English spelling.\nCommon Variations:\n– \"Find the correctly spelt word.\"\n– \"Find the mis-spelt word.\"\n– Phonetic confusions (receive, occurrence, accommodate).\nExclusions:\n– Meaning-based questions (synonyms/antonyms) -> english-vocab-synonyms-antonyms\n– Idioms / One-word substitution -> english-vocab-idioms-oneword",
                'sort_order' => 3,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $vocabMasterId,
                'name' => 'Idioms, Phrases and One-Word Substitution',
                'slug' => 'english-vocab-idioms-oneword',
                'description' => 'Questions that ask for the meaning of an idiom/phrase, require filling a blank with an appropriate idiom/phrase, or ask for the single word that can replace a given expression.',
                'pattern_description' => "Core Pattern:\n- Idiom/Phrase: An idiom or phrase is highlighted; the solver selects its correct meaning, or fills a blank with the idiom that fits the context.\n- One-word substitution: A descriptive sentence or phrase is given, and the solver chooses the single word that best matches that description.\nCommon Variations:\n– Meaning of an idiom / phrase.\n– Sentence-based fill-in with an idiom / phrase.\n– Identifying the idiom / phrase that does not belong (odd one out).\n– \"Choose the correct one-word substitution for the underlined phrase.\"\nExclusions:\n– Synonyms or Antonyms -> english-vocab-synonyms-antonyms\n– Spelling -> english-vocab-spelling",
                'sort_order' => 2,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $vocabMasterId,
                'name' => 'Fill in the Blanks (Vocabulary)',
                'slug' => 'english-vocab-fill-blanks-vocab',
                'description' => 'Questions where a blank is to be filled with a word that fits the meaning of the sentence; the options differ in meaning, not grammatical structure.',
                'pattern_description' => "Core Pattern: The sentence has a blank; the correct choice is determined by the semantics and context of the sentence, not by a grammar rule.\nCommon Variations:\n– Single blank vocabulary.\n– Multiple blanks meaning-based.\n– Passage-based vocabulary blanks.\nExclusions:\n– Grammar-based fill in the blanks (prepositions, tenses) -> english-grammar-fill-blanks-grammar",
                'sort_order' => 4,
                'is_uc' => false,
            ],
            [
                'taxonomy_master_topic_id' => $vocabMasterId,
                'name' => 'UC_English Vocabulary',
                'slug' => 'english-vocab-uc',
                'description' => 'Uncategorized questions from English Vocabulary that do not fit the four defined patterns.',
                'pattern_description' => "Core Pattern: Safety net for rare vocabulary types (e.g., paronyms, analogies, very specific word-usage questions not covered above).\nCommon Variations: Catch-all.\nExclusions: None.",
                'sort_order' => 5,
                'is_uc' => true,
            ],
        ];

        foreach ($categories as $category) {
            DB::table('taxonomy_category_topics')->insert([
                ...$category,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('taxonomy_questions');
        Schema::dropIfExists('taxonomy_category_topics');
        Schema::dropIfExists('taxonomy_master_topics');
        Schema::dropIfExists('taxonomy_subjects');
        Schema::dropIfExists('taxonomy_exams');
    }
};
