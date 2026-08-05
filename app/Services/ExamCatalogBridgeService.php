<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\TaxonomyExam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExamCatalogBridgeService
{
    protected array $legacyColumnCache = [];

    public function activeExams(): Collection
    {
        return TaxonomyExam::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'is_active']);
    }

    public function allExams(): Collection
    {
        return TaxonomyExam::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'is_active']);
    }

    public function resolveTaxonomyExamId(int|string|null $selectedExamId, bool $preferStoredLegacy = true): ?int
    {
        $normalizedId = $this->normalizeId($selectedExamId);
        if (! $normalizedId) {
            return null;
        }

        $taxonomyExam = TaxonomyExam::query()->find($normalizedId);
        $legacyExam = $preferStoredLegacy ? Exam::query()->find($normalizedId) : null;

        if ($taxonomyExam && (! $legacyExam || $this->examsMatch($legacyExam, $taxonomyExam))) {
            return $taxonomyExam->id;
        }

        if ($legacyExam) {
            return $this->findTaxonomyExamForLegacy($legacyExam)?->id;
        }

        if ($taxonomyExam) {
            return $taxonomyExam->id;
        }

        $legacyExam = Exam::query()->find($normalizedId);
        if (! $legacyExam) {
            return null;
        }

        return $this->findTaxonomyExamForLegacy($legacyExam)?->id;
    }

    public function resolveDisplayName(int|string|null $selectedExamId): ?string
    {
        $normalizedId = $this->normalizeId($selectedExamId);
        if (! $normalizedId) {
            return null;
        }

        $legacyExam = Exam::query()->find($normalizedId);
        $taxonomyName = TaxonomyExam::query()->whereKey($normalizedId)->value('name');
        if ($taxonomyName && (! $legacyExam || $this->taxonomyNameMatchesLegacy($taxonomyName, $legacyExam))) {
            return $taxonomyName;
        }

        if ($legacyExam) {
            $mapped = $this->findTaxonomyExamForLegacy($legacyExam);

            return $mapped?->name ?: $legacyExam->name;
        }

        $taxonomyExamId = $this->resolveTaxonomyExamId($normalizedId, false);
        if ($taxonomyExamId) {
            return TaxonomyExam::query()->whereKey($taxonomyExamId)->value('name');
        }

        return null;
    }

    public function resolveLegacyExamId(int|string|null $selectedExamId): ?int
    {
        $normalizedId = $this->normalizeId($selectedExamId);
        if (! $normalizedId) {
            return null;
        }

        $taxonomyExam = TaxonomyExam::query()->find($normalizedId);
        $legacyExam = Exam::query()->find($normalizedId);

        if ($legacyExam && (! $taxonomyExam || $this->examsMatch($legacyExam, $taxonomyExam))) {
            return $legacyExam->id;
        }

        if ($taxonomyExam) {
            return $this->findLegacyExamForTaxonomy($taxonomyExam)?->id;
        }

        return $legacyExam?->id;
    }

    public function prepareStoredSelectedExamId(
        int|string|null $selectedExamId,
        string $table = 'users',
        string $column = 'selected_exam_id',
    ): ?int {
        $normalizedId = $this->normalizeId($selectedExamId);
        if (! $normalizedId) {
            return null;
        }

        if ($this->columnReferencesLegacyExams($table, $column)) {
            return $this->resolveLegacyExamId($normalizedId);
        }

        return $this->resolveTaxonomyExamId($normalizedId, false)
            ?? $this->ensureTaxonomyExamId($normalizedId);
    }

    public function columnReferencesLegacyExams(string $table, string $column = 'selected_exam_id'): bool
    {
        $cacheKey = $table.'.'.$column;

        if (array_key_exists($cacheKey, $this->legacyColumnCache)) {
            return $this->legacyColumnCache[$cacheKey];
        }

        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return $this->legacyColumnCache[$cacheKey] = false;
        }

        $databaseName = DB::getDatabaseName();

        $referencesLegacy = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', $databaseName)
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->where('REFERENCED_TABLE_NAME', 'exams')
            ->exists();

        return $this->legacyColumnCache[$cacheKey] = $referencesLegacy;
    }

    protected function findTaxonomyExamForLegacy(Exam $legacyExam): ?TaxonomyExam
    {
        $slugMatch = TaxonomyExam::query()
            ->where('slug', $legacyExam->slug)
            ->first();

        if ($slugMatch) {
            return $slugMatch;
        }

        return TaxonomyExam::query()
            ->get(['id', 'name', 'slug', 'is_active'])
            ->first(fn (TaxonomyExam $exam) => $this->examLabelsOverlap($exam->name, $exam->slug, (string) $legacyExam->name, (string) $legacyExam->slug));
    }

    protected function ensureTaxonomyExamId(int $selectedExamId): ?int
    {
        $legacyExam = Exam::query()->find($selectedExamId);
        if (! $legacyExam) {
            return null;
        }

        $existingTaxonomyExam = $this->findTaxonomyExamForLegacy($legacyExam);
        if ($existingTaxonomyExam) {
            return $existingTaxonomyExam->id;
        }

        $slug = trim((string) $legacyExam->slug);
        if ($slug === '') {
            $slug = Str::slug((string) $legacyExam->name);
        }

        if ($slug === '') {
            $slug = 'legacy-exam-'.$legacyExam->id;
        }

        $taxonomyExam = TaxonomyExam::query()->firstOrCreate(
            ['slug' => $slug],
            [
                'name' => $legacyExam->name ?: 'Legacy Exam '.$legacyExam->id,
                'description' => $legacyExam->description,
                'is_active' => $legacyExam->status !== 'inactive',
            ]
        );

        return $taxonomyExam->id;
    }

    protected function findLegacyExamForTaxonomy(TaxonomyExam $taxonomyExam): ?Exam
    {
        $slugMatch = Exam::query()
            ->where('slug', $taxonomyExam->slug)
            ->first();

        if ($slugMatch) {
            return $slugMatch;
        }

        return Exam::query()
            ->get(['id', 'name', 'slug'])
            ->first(fn (Exam $exam) => $this->examLabelsOverlap((string) $exam->name, (string) $exam->slug, $taxonomyExam->name, $taxonomyExam->slug));
    }

    protected function normalizeId(int|string|null $selectedExamId): ?int
    {
        if ($selectedExamId === null || $selectedExamId === '') {
            return null;
        }

        $normalizedId = (int) $selectedExamId;

        return $normalizedId > 0 ? $normalizedId : null;
    }

    protected function examsMatch(Exam $legacyExam, TaxonomyExam $taxonomyExam): bool
    {
        return $this->examLabelsOverlap(
            (string) $legacyExam->name,
            (string) $legacyExam->slug,
            (string) $taxonomyExam->name,
            (string) $taxonomyExam->slug
        );
    }

    protected function taxonomyNameMatchesLegacy(string $taxonomyName, Exam $legacyExam): bool
    {
        return $this->examLabelsOverlap($taxonomyName, '', (string) $legacyExam->name, (string) $legacyExam->slug);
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

            return ! in_array($token, ['exam', 'target'], true);
        }));
    }

    protected function tokenSetsOverlap(array $leftTokens, array $rightTokens): bool
    {
        $leftUnique = array_values(array_unique($leftTokens));
        $rightUnique = array_values(array_unique($rightTokens));

        $shorter = count($leftUnique) <= count($rightUnique) ? $leftUnique : $rightUnique;
        $longer = count($leftUnique) <= count($rightUnique) ? $rightUnique : $leftUnique;

        if (count($shorter) < 2) {
            return false;
        }

        foreach ($shorter as $token) {
            if (! in_array($token, $longer, true)) {
                return false;
            }
        }

        return true;
    }
}
