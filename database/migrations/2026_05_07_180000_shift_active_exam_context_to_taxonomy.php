<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropForeignIfExists('users', ['selected_exam_id']);
        $this->dropForeignIfExists('registration_verifications', ['selected_exam_id']);
        $this->dropForeignIfExists('pricing_plans', ['exam_id']);
        $this->dropForeignIfExists('app_notifications', ['exam_id']);
        $this->dropForeignIfExists('readiness_snapshots', ['exam_id']);
        $this->dropForeignIfExists('recommendation_snapshots', ['exam_id']);
        $this->dropForeignIfExists('vini_knowledge', ['exam_id']);
        $this->dropForeignIfExists('vini_logs', ['exam_id']);

        $map = $this->legacyToTaxonomyMap();

        if ($map !== []) {
            $this->syncForeignKeyColumn('users', 'selected_exam_id', $map);
            $this->syncForeignKeyColumn('registration_verifications', 'selected_exam_id', $map);
            $this->syncForeignKeyColumn('pricing_plans', 'exam_id', $map);
            $this->syncForeignKeyColumn('app_notifications', 'exam_id', $map);
            $this->syncForeignKeyColumn('readiness_snapshots', 'exam_id', $map);
            $this->syncForeignKeyColumn('recommendation_snapshots', 'exam_id', $map);
            $this->syncForeignKeyColumn('vini_knowledge', 'exam_id', $map);
            $this->syncForeignKeyColumn('vini_logs', 'exam_id', $map);
            $this->syncJsonExamIds('pricing_plans', 'covered_exam_ids', $map);
            $this->syncJsonExamIds('subscriptions', 'exam_ids', $map);
        }

        $this->addTaxonomyForeignIfMissing('users', 'selected_exam_id');
        $this->addTaxonomyForeignIfMissing('registration_verifications', 'selected_exam_id');
    }

    public function down(): void
    {
        // Intentionally left as a no-op because the taxonomy backfill is lossy
        // and these active tables no longer depend on the legacy exams table.
    }

    protected function legacyToTaxonomyMap(): array
    {
        if (! Schema::hasTable('exams') || ! Schema::hasTable('taxonomy_exams')) {
            return [];
        }

        $legacyExams = DB::table('exams')
            ->select('id', 'slug', 'name')
            ->get();

        $taxonomyExams = DB::table('taxonomy_exams')
            ->select('id', 'slug', 'name')
            ->get();

        if ($legacyExams->isEmpty() || $taxonomyExams->isEmpty()) {
            return [];
        }

        $taxonomyBySlug = $taxonomyExams
            ->filter(fn ($exam) => filled($exam->slug))
            ->keyBy(fn ($exam) => mb_strtolower(trim((string) $exam->slug), 'UTF-8'));
        $taxonomyByName = $taxonomyExams
            ->filter(fn ($exam) => filled($exam->name))
            ->keyBy(fn ($exam) => mb_strtolower(trim((string) $exam->name), 'UTF-8'));

        $map = [];

        foreach ($legacyExams as $legacyExam) {
            $slugKey = mb_strtolower(trim((string) $legacyExam->slug), 'UTF-8');
            $nameKey = mb_strtolower(trim((string) $legacyExam->name), 'UTF-8');
            $match = $taxonomyBySlug->get($slugKey)
                ?: $taxonomyByName->get($nameKey)
                ?: $this->findTaxonomyExamMatch($legacyExam, $taxonomyExams);

            if ($match) {
                $map[(int) $legacyExam->id] = (int) $match->id;
            }
        }

        return $map;
    }

    protected function syncForeignKeyColumn(string $table, string $column, array $map): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        foreach ($map as $legacyId => $taxonomyId) {
            if ($legacyId === $taxonomyId) {
                continue;
            }

            DB::table($table)
                ->where($column, $legacyId)
                ->update([$column => $taxonomyId]);
        }
    }

    protected function syncJsonExamIds(string $table, string $column, array $map): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        DB::table($table)
            ->select('id', $column)
            ->orderBy('id')
            ->get()
            ->each(function ($row) use ($table, $column, $map) {
                $decoded = json_decode((string) ($row->{$column} ?? ''), true);
                if (! is_array($decoded)) {
                    return;
                }

                $updated = collect($decoded)
                    ->map(fn ($value) => (int) ($map[(int) $value] ?? $value))
                    ->filter(fn (int $value) => $value > 0)
                    ->unique()
                    ->values()
                    ->all();

                DB::table($table)
                    ->where('id', $row->id)
                    ->update([$column => json_encode($updated)]);
            });
    }

    protected function dropForeignIfExists(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $tableBlueprint) use ($columns) {
                $tableBlueprint->dropForeign($columns);
            });
        } catch (\Throwable) {
        }
    }

    protected function addTaxonomyForeignIfMissing(string $table, string $column): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $tableBlueprint) use ($column) {
                $tableBlueprint
                    ->foreign($column)
                    ->references('id')
                    ->on('taxonomy_exams')
                    ->nullOnDelete();
            });
        } catch (\Throwable) {
        }
    }

    protected function findTaxonomyExamMatch(object $legacyExam, \Illuminate\Support\Collection $taxonomyExams): ?object
    {
        return $taxonomyExams->first(function ($taxonomyExam) use ($legacyExam) {
            return $this->examLabelsOverlap(
                (string) $legacyExam->name,
                (string) $legacyExam->slug,
                (string) $taxonomyExam->name,
                (string) $taxonomyExam->slug,
            );
        });
    }

    protected function examLabelsOverlap(string $leftName, string $leftSlug, string $rightName, string $rightSlug): bool
    {
        $pairs = [
            [$leftSlug, $rightSlug],
            [$leftName, $rightName],
            [$leftName, $rightSlug],
            [$leftSlug, $rightName],
        ];

        foreach ($pairs as [$left, $right]) {
            $left = trim((string) $left);
            $right = trim((string) $right);

            if ($left === '' || $right === '') {
                continue;
            }

            if (strcasecmp($left, $right) === 0) {
                return true;
            }

            $leftTokens = $this->significantTokens($left);
            $rightTokens = $this->significantTokens($right);

            if ($leftTokens !== [] && $rightTokens !== [] && $this->tokenSetsOverlap($leftTokens, $rightTokens)) {
                return true;
            }
        }

        return false;
    }

    protected function significantTokens(string $value): array
    {
        $normalized = preg_replace('/[^a-z0-9]+/i', ' ', strtolower($value));
        $tokens = preg_split('/\s+/', trim((string) $normalized)) ?: [];

        return array_values(array_filter($tokens, function (string $token): bool {
            if ($token === '' || ctype_digit($token)) {
                return false;
            }

            return ! in_array($token, ['exam', 'test', 'target'], true);
        }));
    }

    protected function tokenSetsOverlap(array $leftTokens, array $rightTokens): bool
    {
        $leftUnique = array_values(array_unique($leftTokens));
        $rightUnique = array_values(array_unique($rightTokens));

        $common = array_values(array_intersect($leftUnique, $rightUnique));

        return count($common) >= min(2, count($leftUnique), count($rightUnique));
    }
};
