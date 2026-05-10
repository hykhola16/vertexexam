<?php

namespace App\Services\Vini;

class ViniClassifierService
{
    public function classify(string $message, array $userContext = []): array
    {
        $text = $this->normalize($message);
        $matchedRules = [];

        if ($text === '') {
            return $this->build('OFF_TOPIC', false, 'low', 'empty_message', ['empty']);
        }

        if ($this->matchesAppFeature($text, $matchedRules)) {
            return $this->build('APP_FEATURE', false, 'high', 'matched_app_feature', $matchedRules);
        }

        if ($this->matchesPersonalizedStudy($text, $matchedRules)) {
            return $this->build('EXAM_SUBJECT', false, 'high', 'matched_personalized_study', $matchedRules, 'PERSONALIZED_STUDY');
        }

        $dynamicExamRules = [];
        if ($this->matchesDynamicExamSubject($text, $userContext, $dynamicExamRules)) {
            return $this->build('EXAM_SUBJECT', true, 'medium', 'matched_dynamic_exam_subject', $dynamicExamRules);
        }

        if ($this->matchesCurrentAffairs($text, $matchedRules)) {
            return $this->build('CURRENT_AFFAIRS', true, 'high', 'matched_current_affairs', $matchedRules);
        }

        if ($this->matchesOffTopic($text, $matchedRules) && ! $this->hasExamContext($text)) {
            return $this->build('OFF_TOPIC', false, 'high', 'matched_off_topic', $matchedRules);
        }

        $needsGrounding = false;
        if ($this->matchesExamSubject($text, $matchedRules, $needsGrounding)) {
            return $this->build('EXAM_SUBJECT', $needsGrounding, $needsGrounding ? 'medium' : 'high', 'matched_exam_subject', $matchedRules);
        }

        if ($this->matchesOffTopic($text, $matchedRules)) {
            return $this->build('OFF_TOPIC', false, 'high', 'matched_off_topic', $matchedRules);
        }

        return $this->build('OFF_TOPIC', false, 'medium', 'fallback_off_topic', ['fallback']);
    }

    public function normalize(string $message): string
    {
        $text = mb_strtolower(trim($message), 'UTF-8');
        $text = preg_replace('/[^\pL\pN\s]/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = ' '.$text.' ';
        $text = strtr($text, [
            ' kon ' => ' kaun ',
            ' kaun h ' => ' kaun hai ',
            ' kya h ' => ' kya hai ',
            ' kb ' => ' kab ',
            ' kha ' => ' kahan ',
            ' kaha ' => ' kahan ',
            ' btao ' => ' batao ',
            ' bta ' => ' batao ',
            ' batana ' => ' batao ',
            ' btana ' => ' batao ',
            ' h ' => ' hai ',
            ' hn ' => ' hain ',
            ' ajj ' => ' aaj ',
            ' currnt ' => ' current ',
            ' cut off ' => ' cutoff ',
            ' cut-off ' => ' cutoff ',
            ' pulser ' => ' pulsar ',
            ' pital ' => ' peetal ',
        ]);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    protected function matchesAppFeature(string $text, array &$matchedRules): bool
    {
        $keywords = [
            'subscription', 'payment', 'login', 'plan', 'upgrade', 'download', 'pdf', 'coins', 'credits',
            'app me', 'app mein', 'mock test kaise', 'test kaha', 'test kahan', 'mentor kaise use',
            'password reset', 'signup', 'sign up', 'otp', 'payment failed', 'ai mentor kaise use karu',
        ];

        $examEscalation = [
            'question galat', 'doubt', 'samjhao', 'solve karo', 'reasoning ka', 'math ka',
            'mock question', 'question samjhao', 'mock test me reasoning', 'mock test ka ye question',
            'study plan', 'daily plan', 'revision plan', 'daily target', 'score kaise', 'weak subject',
            'meri weakness', 'revision kaise', 'kya padhna',
        ];

        foreach ($examEscalation as $phrase) {
            if (str_contains($text, $phrase)) {
                return false;
            }
        }

        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                $matchedRules[] = 'app:'.$keyword;

                return true;
            }
        }

        return false;
    }

    protected function hasExamContext(string $text): bool
    {
        foreach ([
            'exam', 'gk', 'current affairs', 'probability', 'math', 'reasoning', 'question', 'pyq', 'static',
            'history', 'geography', 'polity', 'science', 'article', 'mock test question', 'topic',
        ] as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    protected function matchesPersonalizedStudy(string $text, array &$matchedRules): bool
    {
        $keywords = [
            'meri weakness', 'mere weak', 'weak subject', 'mera score', 'score kaise', 'kya padhna',
            'study plan', 'aaj ka plan', 'today plan', 'performance', 'revision kaise', 'mock test ke according',
            'next 7 days', 'focus karna', 'improve karu', 'improvement plan', 'rank improve', 'plan batao',
            'mock analysis', 'galti kaha ho rhi', 'galti kahan ho rahi', 'mock ke baad kya karu',
            'weak subject batao', 'score kaise badhau', 'score kaise badhega', 'daily plan', 'daily target',
            'study plan bnao', 'study plan banao', 'revision plan', 'revision plan batao', 'revision kaise karu',
            'mera score kaise badhega', 'm score kaise badhau', 'daily plan bnao', 'daily target batao',
        ];

        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                $matchedRules[] = 'personal:'.$keyword;

                return true;
            }
        }

        return false;
    }

    protected function matchesCurrentAffairs(string $text, array &$matchedRules): bool
    {
        if ($this->isStrongOffTopicContext($text)) {
            return false;
        }

        $keywords = [
            'aaj', 'abhi', 'latest', 'current', 'recent', 'today', 'now', 'iss month', 'is mahine',
            'this month', 'monthly current affairs', 'current affairs', 'news', 'update', 'latest update',
            'cm', 'chief minister', 'mukhyamantri', 'governor', 'rajyapal', 'president', 'prime minister',
            'district count', 'kitne district', 'districts', 'aaj ki date', 'result', 'exam date', 'notification',
            'admit card', 'answer key', 'cutoff', 'cut off', 'cut-off', 'vacancy', 'recruitment',
            'syllabus latest', 'exam pattern latest', 'official', 'form date', 'last date',
        ];

        if (preg_match('/\b20(2[4-9]|3\d)\b/u', $text)) {
            $matchedRules[] = 'current:recent_year';

            return true;
        }

        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                $matchedRules[] = 'current:'.$keyword;

                return true;
            }
        }

        return false;
    }

    protected function matchesExamSubject(string $text, array &$matchedRules, bool &$needsGrounding): bool
    {
        $needsGrounding = false;
        $keywords = [
            'math', 'maths', 'reasoning', 'gk', 'history', 'geography', 'polity', 'economy',
            'science', 'hindi', 'english', 'computer', 'haryana gk', 'india gk', 'pyq', 'article',
            'profit and loss', 'blood relation', 'average', 'lcm', 'hcf', 'constitution',
            'nagri', 'panipat', 'gurugram', 'battle', 'question', 'probability',
        ];
        $dynamic = [
            'pattern', 'syllabus', 'date', 'notification', 'cutoff', 'cut off', 'result',
            'admit card', 'answer key', 'vacancy', 'recruitment', 'latest', 'current', 'aaj',
            'abhi', 'updated', 'new', 'official', 'exam date', 'form date', 'last date',
            'district count', 'cm', 'governor', 'mukhyamantri', 'rajyapal',
        ];

        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                $matchedRules[] = 'subject:'.$keyword;
            }
        }

        if (empty($matchedRules) && preg_match('/\b(kab|kahan|kitne|kaise|kya)\b/u', $text)) {
            $matchedRules[] = 'subject:question_form';
        }

        if (empty($matchedRules)) {
            return false;
        }

        foreach ($dynamic as $keyword) {
            if (str_contains($text, $keyword)) {
                $needsGrounding = true;
                $matchedRules[] = 'dynamic:'.$keyword;
                break;
            }
        }

        if (preg_match('/\b(cm|chief minister|governor|rajyapal|mukhyamantri)\b/u', $text)) {
            $needsGrounding = true;
        }

        return true;
    }

    protected function matchesOffTopic(string $text, array &$matchedRules): bool
    {
        if ((str_contains($text, 'ipl') || str_contains($text, 'match')) && str_contains($text, 'probability')) {
            return false;
        }

        if (str_contains($text, 'pulsar') && (str_contains($text, 'gk') || str_contains($text, 'exam'))) {
            return false;
        }

        if (str_contains($text, 'mock test') && str_contains($text, 'question galat')) {
            return false;
        }

        $offTopic = [
            'movie', 'song', 'dating', 'shopping', 'gossip', 'lottery', 'betting', 'stock tip',
            'crypto tip', 'crypto', 'phone price', 'phone ka price', 'mobile price', 'bike mileage', 'bike ka mileage', 'engine cc', 'ipl', 'winner', 'jitega',
            'jeetega', 'prediction', 'predict', 'pulsar', 'pulsar engine', 'car', 'suv', 'girlfriend',
            'relationship', 'future prediction', 'mileage', 'bike',
        ];

        foreach ($offTopic as $keyword) {
            if (str_contains($text, $keyword)) {
                $matchedRules[] = 'off_topic:'.$keyword;

                return true;
            }
        }

        return false;
    }

    protected function matchesDynamicExamSubject(string $text, array $userContext, array &$matchedRules): bool
    {
        $dynamicKeywords = [
            'pattern', 'syllabus', 'date', 'notification', 'cutoff', 'cut off', 'cut-off',
            'latest update', 'exam date', 'form date', 'last date', 'admit card', 'answer key',
            'vacancy', 'recruitment', 'official',
        ];

        $hasDynamicKeyword = false;
        foreach ($dynamicKeywords as $keyword) {
            if (str_contains($text, $keyword)) {
                $matchedRules[] = 'dynamic_exam:'.$keyword;
                $hasDynamicKeyword = true;
            }
        }

        if (! $hasDynamicKeyword) {
            return false;
        }

        if ($this->hasExamScopeSignal($text, $userContext)) {
            $matchedRules[] = 'dynamic_exam:context_scope';

            return true;
        }

        $subjectRules = [];
        $needsGrounding = false;

        if ($this->matchesExamSubject($text, $subjectRules, $needsGrounding)) {
            $matchedRules = array_merge($matchedRules, $subjectRules);

            return true;
        }

        return false;
    }

    protected function hasExamScopeSignal(string $text, array $userContext): bool
    {
        foreach (['hssc', 'ssc', 'railway', 'group d', 'group c', 'cet', 'exam', 'paper', 'recruitment'] as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        $contextParts = array_filter([
            (string) ($userContext['exam_name'] ?? ''),
            (string) ($userContext['target_exam'] ?? ''),
            ...array_map('strval', (array) ($userContext['recent_topics'] ?? [])),
        ]);

        foreach ($contextParts as $part) {
            $normalized = $this->normalize($part);
            if ($normalized !== '' && str_contains($text, $normalized)) {
                return true;
            }
        }

        return false;
    }

    protected function isStrongOffTopicContext(string $text): bool
    {
        $offTopicAnchors = [
            'movie', 'song', 'dating', 'shopping', 'gossip', 'lottery', 'betting', 'stock tip',
            'crypto tip', 'crypto', 'phone price', 'phone ka price', 'mobile price', 'bike mileage', 'bike ka mileage', 'engine cc', 'ipl', 'winner',
            'jitega', 'jeetega', 'prediction', 'predict', 'pulsar', 'pulsar engine', 'car', 'suv',
            'girlfriend', 'relationship', 'future prediction', 'mileage', 'bike',
        ];

        foreach ($offTopicAnchors as $anchor) {
            if (str_contains($text, $anchor)) {
                return true;
            }
        }

        return false;
    }

    protected function build(string $intent, bool $needsGrounding, string $confidence, string $reason, array $matchedRules, ?string $internalIntent = null): array
    {
        return [
            'intent' => $intent,
            'internal_intent' => $internalIntent ?: $intent,
            'needs_grounding' => $needsGrounding,
            'confidence' => $confidence,
            'reason' => $reason,
            'matched_rules' => array_values(array_unique($matchedRules)),
        ];
    }
}
