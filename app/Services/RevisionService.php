<?php

namespace App\Services;

use App\Models\TaxonomyQuestion;
use App\Models\User;
use InvalidArgumentException;

class RevisionService
{
    public function queue(User $user): array
    {
        return app(TaxonomyRevisionService::class)->queue($user);
    }

    public function syncFromAnswer(User $user, mixed $question, bool $isCorrect, string $source = 'wrong_question'): void
    {
        $resolvedQuestion = $this->resolveQuestion($question);
        app(TaxonomyRevisionService::class)->syncFromAnswer($user, $resolvedQuestion, $isCorrect, $source);
    }

    public function toggleBookmark(User $user, mixed $question, bool $bookmarked): void
    {
        $resolvedQuestion = $this->resolveQuestion($question);
        app(TaxonomyRevisionService::class)->toggleBookmark($user, $resolvedQuestion, $bookmarked);
    }

    protected function resolveQuestion(mixed $question): TaxonomyQuestion
    {
        if ($question instanceof TaxonomyQuestion) {
            return $question;
        }

        if (is_object($question) && property_exists($question, 'id')) {
            $resolved = TaxonomyQuestion::query()->find((int) $question->id);
            if ($resolved) {
                return $resolved;
            }
        }

        throw new InvalidArgumentException('RevisionService expects a taxonomy question instance.');
    }
}
