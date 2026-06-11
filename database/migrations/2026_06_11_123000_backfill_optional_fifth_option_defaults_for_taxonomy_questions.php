<?php

use App\Models\TaxonomyQuestion;
use App\Support\Mocks\MockExamRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject.exam')
            ->whereHas('categoryTopic.masterTopic.subject.exam', fn ($query) => $query->where('supports_optional_fifth_option', true))
            ->chunkById(200, function ($questions): void {
                foreach ($questions as $question) {
                    $payload = (array) ($question->payload ?? []);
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
                        ->where('id', $question->id)
                        ->update([
                            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                            'updated_at' => now(),
                        ]);
                }
            });
    }

    public function down(): void
    {
        TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject.exam')
            ->whereHas('categoryTopic.masterTopic.subject.exam', fn ($query) => $query->where('supports_optional_fifth_option', true))
            ->chunkById(200, function ($questions): void {
                foreach ($questions as $question) {
                    $payload = (array) ($question->payload ?? []);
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
                        ->where('id', $question->id)
                        ->update([
                            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                            'updated_at' => now(),
                        ]);
                }
            });
    }
};
