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
        'max_strong_topics' => 3,
        'max_next_steps' => 2,
        'max_insights' => 3,
    ],

    'STRONG_SIGNAL' => [
        'min_question_count' => 3,
        'min_attempted_count' => 2,
        'min_accuracy' => 75.0,
        'max_skip_ratio' => 0.20,
        'max_behavior_ratio' => 0.35,
        'max_weakness_index' => 25.0,
        'min_confidence' => 0.45,
        'min_coverage_ratio' => 0.34,
        'evidence_target_questions' => 6,
        'confidence_target' => 0.80,
        'weights' => [
            'accuracy' => 0.45,
            'behavior' => 0.20,
            'skip' => 0.15,
            'weakness_relief' => 0.10,
            'coverage' => 0.10,
        ],
    ],

    'EMERGING_STRONG_SIGNAL' => [
        'min_question_count' => 2,
        'min_attempted_count' => 1,
        'min_accuracy' => 60.0,
        'max_skip_ratio' => 0.40,
        'max_behavior_ratio' => 0.50,
        'max_weakness_index' => 40.0,
        'min_confidence' => 0.30,
        'min_coverage_ratio' => 0.20,
        'evidence_target_questions' => 4,
        'confidence_target' => 0.60,
        'weights' => [
            'accuracy' => 0.42,
            'behavior' => 0.18,
            'skip' => 0.15,
            'weakness_relief' => 0.10,
            'coverage' => 0.15,
        ],
    ],
];
