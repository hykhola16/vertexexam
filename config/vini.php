<?php

return [
    'enabled' => env('VINI_ENABLED', true),

    'cache' => [
        'ttl_seconds' => (int) env('VINI_CACHE_TTL_SECONDS', 21600),
        'subject_ttl' => (int) env('VINI_SUBJECT_CACHE_TTL', 604800),
        'current_default_ttl' => (int) env('VINI_CURRENT_CACHE_TTL', 3600),
        'current_now_ttl' => (int) env('VINI_CURRENT_NOW_CACHE_TTL', 900),
        'current_month_ttl' => (int) env('VINI_CURRENT_MONTH_CACHE_TTL', 21600),
        'personal_ttl' => (int) env('VINI_PERSONAL_CACHE_TTL', 3600),
        'lock_seconds' => (int) env('VINI_CACHE_LOCK_SECONDS', 10),
    ],

    'memory' => [
        'store' => env('VINI_MEMORY_STORE', 'redis'),
        'ttl_seconds' => (int) env('VINI_MEMORY_TTL_SECONDS', 10800),
        'ttl' => (int) env('VINI_MEMORY_TTL', 3600),
        'max_messages' => (int) env('VINI_MEMORY_MAX_MESSAGES', 3),
        'max_tokens' => (int) env('VINI_MEMORY_MAX_TOKENS', 1000),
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
        'default_free' => (int) env('VINI_DEFAULT_FREE_CREDITS', 0),
        'premium_monthly' => (int) env('VINI_PREMIUM_MONTHLY_CREDITS', 50),
        'cost_per_gemini_call' => (int) env('VINI_COST_PER_GEMINI_CALL', 1),
        'gemini_cost' => (int) env('VINI_GEMINI_COST', 1),
    ],

    'limits' => [
        'requests_per_minute' => (int) env('VINI_REQUESTS_PER_MINUTE', 5),
        'daily_api_limit' => (int) env('VINI_DAILY_API_LIMIT', 5),
        'daily_free_clarifications' => (int) env('VINI_DAILY_FREE_CLARIFICATIONS', 1),
        'max_clarification_chain' => (int) env('VINI_MAX_CLARIFICATION_CHAIN', 3),
    ],

    'search' => [
        'threshold' => (float) env('VINI_SEARCH_THRESHOLD', 0.7),
        'max_results' => (int) env('VINI_SEARCH_MAX_RESULTS', 5),
        'context_token_limit' => (int) env('VINI_SEARCH_CONTEXT_TOKEN_LIMIT', 1500),
        'cache_ttl_seconds' => (int) env('VINI_SEARCH_CACHE_TTL', 86400),
        'typo_tolerance' => [
            'enabled' => true,
            'min_word_size_for_typos' => [
                'one_typo' => 3,
                'two_typos' => 6,
            ],
            'typesense_num_typos' => 2,
            'typesense_typo_tokens_threshold' => 1,
        ],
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

    'logging' => [
        'debug_preview' => env('VINI_DEBUG_PREVIEW', false),
        'preview_ttl_days' => (int) env('VINI_DEBUG_PREVIEW_TTL_DAYS', 7),
    ],

    'review' => [
        'enabled' => env('VINI_REVIEW_ENABLED', true),
    ],

    'realtime' => [
        'enabled' => env('VINI_REALTIME_ENABLED', true),
        'public_host' => env('VINI_WS_HOST'),
        'public_port' => env('VINI_WS_PORT'),
        'public_scheme' => env('VINI_WS_SCHEME'),
        'public_cluster' => env('VINI_WS_CLUSTER'),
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
        'model' => env('VINI_GEMINI_MODEL', env('GEMINI_MODEL', 'gemini-2.5-flash')),
        'grounding_tools' => ['google_search', 'googleSearch'],
        'timeout' => (int) env('VINI_GEMINI_TIMEOUT', 15),
        'temperature' => (float) env('VINI_GEMINI_TEMPERATURE', 0.3),
        'max_output_tokens' => (int) env('VINI_GEMINI_MAX_OUTPUT_TOKENS', 640),
        'max_retries' => (int) env('VINI_GEMINI_MAX_RETRIES', 2),
        'current_affairs_search_enabled' => env('VINI_CURRENT_AFFAIRS_SEARCH', true),
    ],
];
