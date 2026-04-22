<?php

return [
    'density' => [
        'ideal_question_fallback' => 5,
    ],

    'context_weights' => [
        'full' => 1.0,
        'subject' => 0.9,
        'topic' => 0.75,
    ],

    'decay' => [
        'fast_weight' => 0.6,
        'fast_rate' => 0.099,
        'slow_weight' => 0.4,
        'slow_rate' => 0.023,
    ],

    'reliability' => [
        'question_k' => 2,
        'coverage_base' => 0.7,
        'coverage_weight' => 0.3,
    ],

    'velocity' => [
        'lookback' => 3,
        'negative_slope_threshold' => -5.0,
        'positive_slope_threshold' => 5.0,
        'negative_factor' => 0.8,
        'neutral_factor' => 1.0,
        'positive_factor' => 1.2,
    ],

    'weights' => [
        'max_observation_weight' => 1.5,
    ],

    'prior' => [
        'max_weight' => 10.0,
        'questions_divisor' => 5.0,
        'subject_weight' => 0.7,
        'overall_weight' => 0.3,
        'default_mean' => 50.0,
    ],

    'global' => [
        'min' => 20.0,
        'max' => 90.0,
    ],

    'normalization' => [
        'confidence_denominator' => 50.0,
    ],

    'evidence' => [
        'question_scale' => 20.0,
    ],

    'recency' => [
        'days_scale' => 10.0,
        'min_boost' => 0.2,
    ],

    'reports' => [
        'top_limit' => 50,
    ],
];
