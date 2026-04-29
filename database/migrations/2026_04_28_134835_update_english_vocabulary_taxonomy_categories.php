<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $masterTopicId = DB::table('taxonomy_master_topics')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->where('taxonomy_subjects.slug', 'english')
            ->where('taxonomy_master_topics.slug', 'english-vocabulary')
            ->value('taxonomy_master_topics.id');

        if (! $masterTopicId) {
            return;
        }

        $synonymsId = DB::table('taxonomy_category_topics')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->where('slug', 'english-vocab-synonyms')
            ->value('id');

        $antonymsId = DB::table('taxonomy_category_topics')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->where('slug', 'english-vocab-antonyms')
            ->value('id');

        $idiomsId = DB::table('taxonomy_category_topics')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->where('slug', 'english-vocab-idioms-phrases')
            ->value('id');

        DB::transaction(function () use ($now, $masterTopicId, $synonymsId, $antonymsId, $idiomsId) {
            if ($synonymsId) {
                DB::table('taxonomy_category_topics')
                    ->where('id', $synonymsId)
                    ->update([
                        'name' => 'Synonyms and Antonyms',
                        'slug' => 'english-vocab-synonyms-antonyms',
                        'description' => 'Questions that ask for a word of same or opposite meaning to the given word, whether standalone or in a sentence.',
                        'pattern_description' => "Core Pattern: A target word (sometimes highlighted in a sentence) is given; the solver selects the correct synonym or antonym from the options.\nCommon Variations:\n– Standalone word without context.\n– Word embedded in a sentence (bolded / underlined).\n– Formal / informal synonyms or antonyms.\nExclusions:\n– Idioms / Phrases / One-word substitution -> english-vocab-idioms-oneword\n– Spelling -> english-vocab-spelling",
                        'sort_order' => 1,
                        'updated_at' => $now,
                    ]);
            }

            if ($antonymsId && $synonymsId) {
                DB::table('taxonomy_questions')
                    ->where('taxonomy_category_topic_id', $antonymsId)
                    ->update([
                        'taxonomy_category_topic_id' => $synonymsId,
                        'updated_at' => $now,
                    ]);
            }

            if ($idiomsId) {
                DB::table('taxonomy_category_topics')
                    ->where('id', $idiomsId)
                    ->update([
                        'name' => 'Idioms, Phrases and One-Word Substitution',
                        'slug' => 'english-vocab-idioms-oneword',
                        'description' => 'Questions that ask for the meaning of an idiom/phrase, require filling a blank with an appropriate idiom/phrase, or ask for the single word that can replace a given expression.',
                        'pattern_description' => "Core Pattern:\n- Idiom/Phrase: An idiom or phrase is highlighted; the solver selects its correct meaning, or fills a blank with the idiom that fits the context.\n- One-word substitution: A descriptive sentence or phrase is given, and the solver chooses the single word that best matches that description.\nCommon Variations:\n– Meaning of an idiom / phrase.\n– Sentence-based fill-in with an idiom / phrase.\n– Identifying the idiom / phrase that does not belong (odd one out).\n– \"Choose the correct one-word substitution for the underlined phrase.\"\nExclusions:\n– Synonyms or Antonyms -> english-vocab-synonyms-antonyms\n– Spelling -> english-vocab-spelling",
                        'sort_order' => 2,
                        'updated_at' => $now,
                    ]);
            }

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-spelling')
                ->update([
                    'name' => 'Spellings / Detecting Mis-spelt Words',
                    'description' => 'Questions where the solver must identify the correctly spelt word or the mis-spelt word among options.',
                    'pattern_description' => "Core Pattern: Four words are given; one has a spelling mistake (or one is correctly spelt). The solver locates the error based on standard English spelling.\nCommon Variations:\n– \"Find the correctly spelt word.\"\n– \"Find the mis-spelt word.\"\n– Phonetic confusions (receive, occurrence, accommodate).\nExclusions:\n– Meaning-based questions (synonyms/antonyms) -> english-vocab-synonyms-antonyms\n– Idioms / One-word substitution -> english-vocab-idioms-oneword",
                    'sort_order' => 3,
                    'updated_at' => $now,
                ]);

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-fill-blanks-vocab')
                ->update([
                    'name' => 'Fill in the Blanks (Vocabulary)',
                    'description' => 'Questions where a blank is to be filled with a word that fits the meaning of the sentence; the options differ in meaning, not grammatical structure.',
                    'pattern_description' => "Core Pattern: The sentence has a blank; the correct choice is determined by the semantics and context of the sentence, not by a grammar rule.\nCommon Variations:\n– Single blank vocabulary.\n– Multiple blanks meaning-based.\n– Passage-based vocabulary blanks.\nExclusions:\n– Grammar-based fill in the blanks (prepositions, tenses) -> english-grammar-fill-blanks-grammar",
                    'sort_order' => 4,
                    'updated_at' => $now,
                ]);

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-uc')
                ->update([
                    'name' => 'UC_English Vocabulary',
                    'description' => 'Uncategorized questions from English Vocabulary that do not fit the four defined patterns.',
                    'pattern_description' => 'Core Pattern: Safety net for rare vocabulary types (e.g., paronyms, analogies, very specific word-usage questions not covered above).'."\n".'Common Variations: Catch-all.'."\n".'Exclusions: None.',
                    'sort_order' => 5,
                    'updated_at' => $now,
                ]);

            if ($antonymsId) {
                DB::table('taxonomy_category_topics')
                    ->where('id', $antonymsId)
                    ->delete();
            }

            foreach ([
                'english-vocab-synonyms' => 'english-vocab-synonyms-antonyms',
                'english-vocab-antonyms' => 'english-vocab-synonyms-antonyms',
                'english-vocab-idioms-phrases' => 'english-vocab-idioms-oneword',
            ] as $from => $to) {
                $this->rewritePayloadCategorySlug($from, $to, $now);
            }
        });
    }

    public function down(): void
    {
        $now = now();

        $masterTopicId = DB::table('taxonomy_master_topics')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->where('taxonomy_subjects.slug', 'english')
            ->where('taxonomy_master_topics.slug', 'english-vocabulary')
            ->value('taxonomy_master_topics.id');

        if (! $masterTopicId) {
            return;
        }

        DB::transaction(function () use ($now, $masterTopicId) {
            $synonymsId = DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-synonyms-antonyms')
                ->value('id');

            $antonymsId = DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-antonyms')
                ->value('id');

            if (! $antonymsId) {
                $antonymsId = DB::table('taxonomy_category_topics')->insertGetId([
                    'taxonomy_master_topic_id' => $masterTopicId,
                    'name' => 'Antonyms',
                    'slug' => 'english-vocab-antonyms',
                    'description' => 'Questions asking for words with opposite meaning.',
                    'pattern_description' => 'Choose the option that expresses the opposite meaning of the given word.',
                    'sort_order' => 2,
                    'is_uc' => false,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($synonymsId) {
                DB::table('taxonomy_category_topics')
                    ->where('id', $synonymsId)
                    ->update([
                        'name' => 'Synonyms',
                        'slug' => 'english-vocab-synonyms',
                        'description' => 'Questions asking for words with similar meaning.',
                        'pattern_description' => 'Select the option with the same or nearest meaning to the target word, whether standalone or used in context.',
                        'sort_order' => 1,
                        'updated_at' => $now,
                    ]);
            }

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-idioms-oneword')
                ->update([
                    'name' => 'Idioms & Phrases',
                    'slug' => 'english-vocab-idioms-phrases',
                    'description' => 'Meaning or usage of idioms and phrases.',
                    'pattern_description' => 'Applied when the learner must decode or choose the right idiom/phrase for a meaning or context.',
                    'sort_order' => 4,
                    'updated_at' => $now,
                ]);

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-spelling')
                ->update([
                    'description' => 'Identify correctly spelt or misspelt words.',
                    'pattern_description' => 'Used when the task is to detect spelling correctness among multiple options.',
                    'sort_order' => 3,
                    'updated_at' => $now,
                ]);

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-fill-blanks-vocab')
                ->update([
                    'description' => 'Blank filling where semantic fit, not grammar alone, decides the answer.',
                    'pattern_description' => 'Use when options differ mainly by meaning and the sentence context determines the correct vocabulary choice.',
                    'sort_order' => 5,
                    'updated_at' => $now,
                ]);

            DB::table('taxonomy_category_topics')
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->where('slug', 'english-vocab-uc')
                ->update([
                    'description' => 'Safety-net bucket for vocabulary questions that do not fit the defined patterns.',
                    'pattern_description' => 'Use for uncategorized vocabulary questions such as one-word substitution, analogies, or rare vocabulary patterns.',
                    'sort_order' => 6,
                    'updated_at' => $now,
                ]);

            if ($synonymsId) {
                DB::table('taxonomy_questions')
                    ->where('taxonomy_category_topic_id', $synonymsId)
                    ->where(function ($query) {
                        $query->where('question_text', 'like', '%opposite meaning%')
                            ->orWhere('question_text', 'like', '%antonym%')
                            ->orWhere('payload->question_text_en', 'like', '%opposite meaning%')
                            ->orWhere('payload->question_text_en', 'like', '%antonym%');
                    })
                    ->update([
                        'taxonomy_category_topic_id' => $antonymsId,
                        'updated_at' => $now,
                    ]);
            }

            foreach ([
                'english-vocab-synonyms-antonyms' => 'english-vocab-synonyms',
                'english-vocab-idioms-oneword' => 'english-vocab-idioms-phrases',
            ] as $from => $to) {
                $this->rewritePayloadCategorySlug($from, $to, $now);
            }
        });
    }

    protected function rewritePayloadCategorySlug(string $from, string $to, $now): void
    {
        $rows = DB::table('taxonomy_questions')
            ->select('id', 'payload')
            ->where('payload->category_slug', $from)
            ->get();

        foreach ($rows as $row) {
            $payload = json_decode((string) $row->payload, true);

            if (! is_array($payload)) {
                continue;
            }

            $payload['category_slug'] = $to;

            DB::table('taxonomy_questions')
                ->where('id', $row->id)
                ->update([
                    'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ]);
        }
    }
};
