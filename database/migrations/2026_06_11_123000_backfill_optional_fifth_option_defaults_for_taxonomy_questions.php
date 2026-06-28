<?php

use App\Support\Mocks\MockExamRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('taxonomy_questions')
            ->join('taxonomy_category_topics', 'taxonomy_category_topics.id', '=', 'taxonomy_questions.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.id', '=', 'taxonomy_category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->join('taxonomy_exams', 'taxonomy_exams.id', '=', 'taxonomy_subjects.taxonomy_exam_id')
            ->where('taxonomy_exams.supports_optional_fifth_option', true)
            ->select('taxonomy_questions.id as question_id', 'taxonomy_questions.payload')
            ->orderBy('taxonomy_questions.id')
            ->chunkById(200, function ($questions): void {
                foreach ($questions as $question) {
                    $payload = json_decode((string) ($question->payload ?? ''), true);
                    $payload = is_array($payload) ? $payload : [];
                    $changed = false;

                    if (trim((string) ($payload['option_e_en'] ?? '')) === '') {
                        $payload['option_e_en'] = MockExamRules::NOT_ATTEMPTED_TEXT_EN;
                        $changed = true;
                    }

                    if (trim((string) ($payload['option_e_hi'] ?? '')) === '') {
                        $payload['option_e_hi'] = MockExamRules::NOT_ATTEMPTED_TEXT_HI;
                        $changed = true;
                    }

                    if (! $changed) {
                        continue;
                    }

                    DB::table('taxonomy_questions')
                        ->where('id', $question->question_id)
                        ->update([
                            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                            'updated_at' => now(),
                        ]);
                }
            }, 'taxonomy_questions.id', 'question_id');
    }

    public function down(): void
    {
        DB::table('taxonomy_questions')
            ->join('taxonomy_category_topics', 'taxonomy_category_topics.id', '=', 'taxonomy_questions.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.id', '=', 'taxonomy_category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->join('taxonomy_exams', 'taxonomy_exams.id', '=', 'taxonomy_subjects.taxonomy_exam_id')
            ->where('taxonomy_exams.supports_optional_fifth_option', true)
            ->select('taxonomy_questions.id as question_id', 'taxonomy_questions.payload')
            ->orderBy('taxonomy_questions.id')
            ->chunkById(200, function ($questions): void {
                foreach ($questions as $question) {
                    $payload = json_decode((string) ($question->payload ?? ''), true);
                    $payload = is_array($payload) ? $payload : [];
                    $changed = false;

                    if (($payload['option_e_en'] ?? null) === MockExamRules::NOT_ATTEMPTED_TEXT_EN) {
                        $payload['option_e_en'] = null;
                        $changed = true;
                    }

                    if (($payload['option_e_hi'] ?? null) === MockExamRules::NOT_ATTEMPTED_TEXT_HI) {
                        $payload['option_e_hi'] = null;
                        $changed = true;
                    }

                    if (! $changed) {
                        continue;
                    }

                    DB::table('taxonomy_questions')
                        ->where('id', $question->question_id)
                        ->update([
                            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                            'updated_at' => now(),
                        ]);
                }
            }, 'taxonomy_questions.id', 'question_id');
    }
};
