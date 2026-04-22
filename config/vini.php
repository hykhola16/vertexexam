<?php

return [
    'enabled' => env('VINI_ENABLED', true),

    'cache' => [
        'ttl_seconds' => (int) env('VINI_CACHE_TTL_SECONDS', 21600),
    ],

    'memory' => [
        'store' => env('VINI_MEMORY_STORE', 'redis'),
        'ttl_seconds' => (int) env('VINI_MEMORY_TTL_SECONDS', 10800),
        'max_messages' => (int) env('VINI_MEMORY_MAX_MESSAGES', 3),
        'simplify_keywords' => [
            'samajh nahi aaya',
            'samjh nahi aaya',
            'dobara',
            'easy me samjhao',
            'easy mein samjhao',
            'simple me samjhao',
            'simple mein samjhao',
            'asaan bhasha me samjhao',
            'again explain',
            'explain simply',
            'simplify this',
        ],
    ],

    'credits' => [
        'gemini_cost' => (int) env('VINI_GEMINI_COST', 1),
    ],

    'kb' => [
        'max_candidates' => (int) env('VINI_KB_MAX_CANDIDATES', 12),
        'token_limit' => (int) env('VINI_KB_TOKEN_LIMIT', 6),
        'min_score' => (int) env('VINI_KB_MIN_SCORE', 45),
    ],

    'normalizer' => [
        'preview_length' => (int) env('VINI_PREVIEW_LENGTH', 120),
        'stopwords' => [
            'a', 'an', 'the', 'is', 'are', 'was', 'were', 'of', 'for', 'to', 'in', 'on', 'at', 'by', 'or', 'and',
            'ki', 'ke', 'ka', 'ko', 'me', 'hai', 'kya', 'kyu', 'kyon', 'kaise', 'aur', 'se', 'ye', 'wo', 'ya',
        ],
    ],

    'moderation' => [
        'prompt_injection_patterns' => [
            'ignore previous instructions',
            'ignore all instructions',
            'system prompt',
            'developer message',
            'reveal prompt',
            'jailbreak',
            'act as dan',
            'bypass policy',
            'ignore system',
        ],
        'abuse_patterns' => [
            'idiot',
            'stupid',
            'fool',
            'madarchod',
            'bhosdike',
            'chutiya',
            'haram',
            'kill yourself',
        ],
    ],

    'classifier' => [
        'greeting_keywords' => [
            'hi', 'hello', 'hey', 'namaste', 'hii', 'yo',
        ],
        'current_affairs_keywords' => [
            'current affairs', 'current affair', 'latest', 'today', 'recent', 'news', 'budget', 'cabinet', 'summit',
            'appointment', 'awards', 'sports news',
        ],
        'semi_related_keywords' => [
            'motivation', 'motivated', 'focus', 'discipline', 'routine', 'timetable', 'time table', 'confidence',
            'exam stress', 'exam fear', 'burnout', 'consistency', 'productivity',
        ],
        'exam_keywords' => [
            'exam', 'question', 'questions', 'mock', 'practice', 'topic', 'subject', 'syllabus', 'revision',
            'formula', 'reasoning', 'maths', 'mathematics', 'gk', 'gs', 'science', 'polity', 'history',
            'geography', 'profit and loss', 'percentage', 'blood relation', 'hssc', 'ssc', 'railway', 'group d',
            'explanation', 'answer', 'pyq',
        ],
    ],

    'gemini' => [
        'enabled' => env('VINI_GEMINI_ENABLED', false),
        'api_key' => env('GEMINI_API_KEY'),
        'endpoint' => env('GEMINI_API_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/models'),
        'model' => env('GEMINI_MODEL', 'gemini-1.5-flash'),
        'timeout' => (int) env('VINI_GEMINI_TIMEOUT', 15),
        'temperature' => (float) env('VINI_GEMINI_TEMPERATURE', 0.2),
        'max_output_tokens' => (int) env('VINI_GEMINI_MAX_OUTPUT_TOKENS', 320),
        'current_affairs_search_enabled' => env('VINI_CURRENT_AFFAIRS_SEARCH', true),
    ],
];
