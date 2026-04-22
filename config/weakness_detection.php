<?php

return [
    'ERROR_WEIGHTS' => [
        'easy' => 1.0,
        'medium' => 0.7,
        'hard' => 0.4,
    ],

    'SKIP_WEIGHTS' => [
        'easy' => 1.0,
        'medium' => 0.7,
        'hard' => 0.3,
    ],

    'BEHAVIOR_WEIGHTS' => [
        'skip' => 0.5,
        'time' => 0.3,
        'indecision' => 0.2,
    ],

    'BEHAVIOR_CAP' => 0.15,
    'CONFIDENCE_K' => 2,

    'HARD_ESCALATION_GAIN' => 0.2,
    'SKIP_ESCALATION_GAIN' => 0.2,

    'TIME_CONFIG' => [
        'center' => 0.6,
        'slope' => 1.4,
        'fast_wrong_floor' => 0.1,
        'correct_time_scale' => 0.5,
    ],

    'DEFAULT_EXPECTED_TIME' => [
        'easy' => 45,
        'medium' => 90,
        'hard' => 150,
    ],

    'SKIP_OPTION_KEYS' => ['E'],
    'EXPECTED_TIME_METADATA_KEY' => 'expected_time',
    'CUTOFF_META_KEYS' => ['cutoff_score', 'expected_cutoff'],
    'CUTOFF_RANGE_META_KEYS' => [
        'min' => ['cutoff_min', 'expected_cutoff_min'],
        'max' => ['cutoff_max', 'expected_cutoff_max'],
    ],

    'UI' => [
        'close_gap' => 10,
        'strong_weakness_max' => 25,
        'close_weakness_max' => 55,
        'max_weak_topics' => 3,
        'max_next_steps' => 2,
        'max_insights' => 3,
    ],
];
