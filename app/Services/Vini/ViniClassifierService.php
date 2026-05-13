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

        if ($this->matchesAiIdentity($text, $matchedRules)) {
            return $this->build('AI_IDENTITY', false, 'high', 'matched_ai_identity', $matchedRules);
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
            ' hryna ' => ' haryana ',
            ' haryanaa ' => ' haryana ',
            ' hryana ' => ' haryana ',
            ' hrayana ' => ' haryana ',
            ' hrynaa ' => ' haryana ',
            ' haryana rajya ' => ' haryana ',
            ' kb ' => ' kab ',
            ' bna ' => ' bana ',
            ' bna tha ' => ' bana tha ',
            ' bna tha ' => ' bana tha ',
            ' kon ' => ' kaun ',
            ' kaun h ' => ' kaun hai ',
            ' kya h ' => ' kya hai ',
            ' kha ' => ' kahan ',
            ' kaha ' => ' kahan ',
            ' btao ' => ' batao ',
            ' bta ' => ' batao ',
            ' batana ' => ' batao ',
            ' btana ' => ' batao ',
            ' kese ' => ' kaise ',
            ' khte ' => ' kahte ',
            ' khte h ' => ' kahte hain ',
            ' kise khte ' => ' kise kahte ',
            ' ptl ' => ' peetal ',
            ' ngr ' => ' nagri ',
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

    protected function containsKeyword(string $text, string $keyword): bool
    {
        $needle = $this->normalize($keyword);
        if ($needle === '') {
            return false;
        }

        $pattern = '/(?<![\pL\pN])'.preg_quote($needle, '/').'(?![\pL\pN])/u';

        return preg_match($pattern, $text) === 1;
    }

    protected function matchesAppFeature(string $text, array &$matchedRules): bool
    {
        $keywords = [
            'subscription', 'payment', 'login', 'plan', 'upgrade', 'download', 'pdf', 'coins', 'credits',
            'app me', 'app mein', 'mock test kaise', 'test kaha', 'test kahan', 'mentor kaise use',
            'password reset', 'signup', 'sign up', 'otp', 'payment failed', 'ai mentor kaise use karu',
            'plan active', 'subscription active', 'vini credits', 'credits kitne',
        ];

        $examEscalation = [
            'question galat', 'doubt', 'samjhao', 'solve karo', 'reasoning ka', 'math ka',
            'mock question', 'question samjhao', 'mock test me reasoning', 'mock test ka ye question',
            'study plan', 'daily plan', 'revision plan', 'daily target', 'score kaise', 'weak subject',
            'meri weakness', 'revision kaise', 'kya padhna',
        ];

        foreach ($examEscalation as $phrase) {
            if ($this->containsKeyword($text, $phrase)) {
                return false;
            }
        }

        foreach ($keywords as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
                $matchedRules[] = 'app:'.$keyword;

                return true;
            }
        }

        return false;
    }

    protected function matchesAiIdentity(string $text, array &$matchedRules): bool
    {
        $keywords = [
            'tum kon ho', 'tum kaun ho', 'tera naam kya hai', 'tumhara naam kya hai',
            'kya tum ai ho', 'kya tu ai ho', 'tumhe kisne banaya', 'tum kab bani',
            'kya tum insaan ho', 'kya tu insaan ho', 'tum kya kar sakti ho', 'tum kya kya kar sakti ho',
            'kya tu mock generate kar sakti hai', 'kya tu mock generate kar sakti h',
            'kya tu notes bana sakti hai', 'kya tu maths solve kar sakti hai',
            'kya tu current affairs bata sakti hai', 'vertex exam kya hai',
            'vertex exam kis company ka hai', 'app ka owner kaun hai', 'app ka owner kon hai',
            'ye app kisne banayi', 'ye app kisne banai', 'company ka naam kya hai',
            'vertex exam ka owner kon hai', 'vertex exam ka owner kaun hai',
            'owner kon hai', 'owner kaun hai', 'founder kon hai', 'founder kaun hai',
        ];

        foreach ($keywords as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
                $matchedRules[] = 'identity:'.$keyword;

                return true;
            }
        }

        return false;
    }

    protected function hasExamContext(string $text): bool
    {
        foreach ([
            'exam', 'gk', 'current affairs', 'probability', 'math', 'reasoning', 'question', 'pyq', 'static',
            'history', 'geography', 'polity', 'science', 'article', 'mock test question', 'topic', 'ratio',
            'proportion', 'percentage', 'distance', 'train', 'coding decoding', 'directive principles',
            'fundamental rights', 'photosynthesis', 'cell membrane', 'grammar', 'noun', 'pronoun',
            'subject verb agreement', 'muhavara', 'democracy', 'mensuration', 'respiration', 'breathing',
            'latitude', 'longitude', 'synonym', 'antonym', 'mughal', 'हरियाणा', 'पीतल', 'संधि',
        ] as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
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
            'which subject is weakest', 'my weak subject', 'improve my score', 'daily study plan',
            'improve kaise karu', 'kaise improve karu',
        ];

        foreach ($keywords as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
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
            'syllabus latest', 'exam pattern latest', 'official', 'form date', 'last date', 'आज की', 'जिले',
        ];

        if (preg_match('/\b20(2[4-9]|3\d)\b/u', $text)) {
            $matchedRules[] = 'current:recent_year';

            return true;
        }

        foreach ($keywords as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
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
            'nagri', 'panipat', 'gurugram', 'battle', 'question', 'probability', 'mensuration',
            'explanation', 'sandhi', 'samas', 'parts of speech', 'noun', 'antonym', 'synonym', 'haryana',
            'हरियाणा', 'पीतल', 'संधि', 'समास',
        ];
        $dynamic = [
            'pattern', 'syllabus', 'date', 'notification', 'cutoff', 'cut off', 'result',
            'admit card', 'answer key', 'vacancy', 'recruitment', 'latest', 'current', 'aaj',
            'abhi', 'updated', 'new', 'official', 'exam date', 'form date', 'last date',
            'district count', 'cm', 'governor', 'mukhyamantri', 'rajyapal',
        ];

        foreach ($keywords as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
                $matchedRules[] = 'subject:'.$keyword;
            }
        }

        if (empty($matchedRules)) {
            foreach ([
                'batao', 'samjhao', 'explain', 'difference', 'solve', 'formula', 'rule', 'example',
                'meaning', 'function', 'concept', 'chapter', 'notes', 'grammar', 'vyakaran', 'muhavara',
                'yaad', 'remember', 'practice question', 'order', 'short trick',
            ] as $signal) {
                if ($this->containsKeyword($text, $signal)) {
                    $matchedRules[] = 'subject:learning_intent';
                    break;
                }
            }
        }

        if (empty($matchedRules) && preg_match('/\b\d+\s*(percent|%)\b/u', $text)) {
            $matchedRules[] = 'subject:numeric_pattern';
        }

        if (empty($matchedRules) && preg_match('/\b(kab|kahan|kitne|kaise|kya)\b/u', $text)) {
            $matchedRules[] = 'subject:question_form';
        }

        if (empty($matchedRules)) {
            return false;
        }

        foreach ($dynamic as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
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
        if (($this->containsKeyword($text, 'ipl') || $this->containsKeyword($text, 'match')) && $this->containsKeyword($text, 'probability')) {
            return false;
        }

        if ($this->containsKeyword($text, 'pulsar') && ($this->containsKeyword($text, 'gk') || $this->containsKeyword($text, 'exam'))) {
            return false;
        }

        if ($this->containsKeyword($text, 'mock test') && $this->containsKeyword($text, 'question galat')) {
            return false;
        }

        $offTopic = [
            'movie', 'song', 'dating', 'shopping', 'gossip', 'lottery', 'betting', 'stock tip',
            'crypto tip', 'crypto', 'phone price', 'phone ka price', 'mobile price', 'bike mileage', 'bike ka mileage', 'engine cc', 'ipl', 'winner', 'jitega',
            'jeetega', 'prediction', 'predict', 'pulsar', 'pulsar engine', 'car', 'suv', 'girlfriend',
            'relationship', 'future prediction', 'mileage', 'bike',
        ];

        foreach ($offTopic as $keyword) {
            if ($this->containsKeyword($text, $keyword)) {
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
            if ($this->containsKeyword($text, $keyword)) {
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
            if ($this->containsKeyword($text, $keyword)) {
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
            if ($normalized !== '' && $this->containsKeyword($text, $normalized)) {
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
            if ($this->containsKeyword($text, $anchor)) {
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
