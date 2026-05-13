<?php

namespace App\Services\Vini;

class ViniAnswerQualityService
{
    public function assess(string $query, string $message): array
    {
        $queryText = mb_strtolower(trim($query), 'UTF-8');
        $answerText = trim($message);
        $answerLength = mb_strlen($answerText);
        $subject = $this->detectSubject($queryText);
        $minLength = $this->minimumLengthFor($subject);
        $reasons = [];

        if ($answerText === '') {
            $reasons[] = 'empty';
        }

        if ($this->looksLikeRawStructuredOutput($answerText)) {
            $reasons[] = 'raw_structured_output';
        }

        if ($answerLength < $minLength) {
            $reasons[] = 'too_short';
        }

        if ($this->endsAbruptly($answerText)) {
            $reasons[] = 'abrupt_end';
        }

        if (! $this->hasDirectAnswerSignal($queryText, $answerText)) {
            $reasons[] = 'missing_direct_answer';
        }

        if ($subject === 'math' && ! $this->mathLooksComplete($answerText)) {
            $reasons[] = 'math_missing_formula_or_steps';
        }

        if ($subject === 'grammar' && ! $this->grammarLooksComplete($answerText)) {
            $reasons[] = 'grammar_missing_definition_or_example';
        }

        return [
            'subject' => $subject,
            'min_length' => $minLength,
            'is_weak' => ! empty($reasons),
            'reasons' => array_values(array_unique($reasons)),
            'length' => $answerLength,
        ];
    }

    public function buildRetryPrompt(string $query, string $subject, array $reasons, bool $grounding = false): string
    {
        $subjectHint = match ($subject) {
            'math' => 'Include formula and 1 short worked explanation or step.',
            'reasoning' => 'Explain the concept clearly and mention the shortcut/rule if useful.',
            'grammar' => 'Give a clear definition and one simple example.',
            'science' => 'Define the concept and add one practical example or key point.',
            'gk' => 'Answer directly first, then add one short supporting fact.',
            default => 'Answer directly in 3 to 5 complete sentences.',
        };

        $groundingRule = $grounding
            ? 'If a latest/current fact is uncertain, say that clearly instead of failing.'
            : 'Use standard exam knowledge confidently for stable topics.';

        $reasonText = implode(', ', $reasons);

        return trim(<<<PROMPT
You are Vini Ma'am, an exam-prep teacher.

Student question:
{$query}

Your previous answer quality was weak because: {$reasonText}

Rewrite the answer.
Rules:
- Answer in simple Hinglish.
- Give a direct answer in the first sentence.
- {$subjectHint}
- No JSON.
- No markdown fences.
- Keep it concise but complete.
- {$groundingRule}
PROMPT);
    }

    protected function detectSubject(string $query): string
    {
        if (preg_match('/\b(lcm|hcf|ratio|average|interest|equation|formula|probability|mensuration|speed|distance|boat)\b/u', $query) === 1) {
            return 'math';
        }

        if (preg_match('/\b(reasoning|coding|decoding|blood relation|series|analogy)\b/u', $query) === 1) {
            return 'reasoning';
        }

        if (preg_match('/\b(noun|pronoun|parts of speech|sandhi|samas|synonym|antonym|grammar|vyakaran)\b/u', $query) === 1
            || preg_match('/(संधि|समास|विलोम|पर्यायवाची)/u', $query) === 1) {
            return 'grammar';
        }

        if (preg_match('/\b(photosynthesis|cell|respiration|science)\b/u', $query) === 1) {
            return 'science';
        }

        return 'gk';
    }

    protected function minimumLengthFor(string $subject): int
    {
        return match ($subject) {
            'gk' => 180,
            'math' => 350,
            'reasoning' => 300,
            'grammar' => 250,
            'science' => 250,
            default => 180,
        };
    }

    protected function looksLikeRawStructuredOutput(string $message): bool
    {
        $trimmed = ltrim($message);

        return str_starts_with($trimmed, '{')
            || str_starts_with($trimmed, '[')
            || str_starts_with(strtolower($trimmed), '```json')
            || preg_match('/"(type|message|confidence|sources)"\s*:/', $trimmed) === 1;
    }

    protected function endsAbruptly(string $message): bool
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return true;
        }

        if (preg_match('/[.!?।]$/u', $trimmed) === 1) {
            return false;
        }

        return preg_match('/\b(and|or|because|with|using|jaise|aur|kyunki|lekin|par|ya)\s*$/iu', $trimmed) === 1
            || mb_strlen($trimmed) < 120;
    }

    protected function hasDirectAnswerSignal(string $query, string $message): bool
    {
        $answer = mb_strtolower($message, 'UTF-8');

        if (preg_match('/\b(kya|what|kab|when|kaun|who|kitni|kitne|how|difference|formula)\b/u', $query) !== 1) {
            return true;
        }

        return preg_match('/\b(hota|hoti|hai|tha|thi|formula|difference|means|called|kehte|kahte)\b/u', $answer) === 1
            || preg_match('/[=:\-]/u', $answer) === 1;
    }

    protected function mathLooksComplete(string $message): bool
    {
        $answer = mb_strtolower($message, 'UTF-8');

        return preg_match('/\b(formula|shortcut|step|steps|pehle|phir|equals|hota hai|hoti hai)\b/u', $answer) === 1
            || preg_match('/[=+\-*\/]/u', $message) === 1;
    }

    protected function grammarLooksComplete(string $message): bool
    {
        $answer = mb_strtolower($message, 'UTF-8');

        $hasDefinition = preg_match('/\b(hota hai|hoti hai|kahte hain|definition|means)\b/u', $answer) === 1;
        $hasExample = preg_match('/\b(udaharan|example|jaise|for example)\b/u', $answer) === 1;

        return $hasDefinition && $hasExample;
    }
}
