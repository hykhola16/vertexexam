<?php

return [
    'days_cap' => 60,
    'cooldown_days' => 2,
    'time_decay_days' => 5.0,
    'grace_days' => 3,
    'practice_divisor' => 40.0,
    'practice_floor' => 0.4,
    'weakness_base' => 0.7,
    'weakness_weight' => 0.3,
    'revision_readiness' => [
        'min_questions' => 3,
        'ideal_ratio' => 0.4,
    ],
    'strong_topic' => [
        'weakness_lt' => 30.0,
        'days_gt' => 10,
        'min_questions' => 8,
        'boost' => 1.1,
    ],
    'weak_overlap' => [
        'limit' => 5,
        'recent_days_gate' => 10,
        'penalty' => 0.9,
    ],
    'spread_exponent' => 1.3,
    'threshold' => 0.1,
    'candidates_limit' => 15,
    'max_per_subject' => 2,
    'today_pack' => [
        'min' => 5,
        'max' => 7,
    ],
    'question_pack' => [
        'topic_limit' => 5,
        'question_count' => 20,
    ],

    'discovery' => [
        'default_weakness' => 50.0,
        'subject_gap_weight' => 0.5,
        'weakness_weight' => 0.3,
        'question_bank_weight' => 0.2,
        'candidates_limit' => 15,
        'max_per_subject' => 2,
        'today_pack' => [
            'min' => 5,
            'max' => 7,
        ],
        'question_pack' => [
            'topic_limit' => 5,
            'question_count' => 20,
        ],
        'empty_message' => "Great! You've already touched all available topics. Use coverage gap for revision now.",
    ],

    'default_weakness' => 50.0,
    'empty_message' => "Great! You're up to date. Take a mock to find new weak areas.",
];
