<?php

use App\Models\Question;
use App\Models\TaxonomyQuestion;

return [
    'driver' => env('SCOUT_DRIVER', env('VINI_SEARCH_DRIVER', null)),
    'prefix' => env('SCOUT_PREFIX', ''),
    'queue' => env('SCOUT_QUEUE', false),
    'after_commit' => false,
    'chunk' => [
        'searchable' => 500,
        'unsearchable' => 500,
    ],
    'soft_delete' => false,
    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST'),
        'key' => env('MEILISEARCH_KEY'),
        'index-settings' => [
            Question::class => [
                'searchableAttributes' => ['question', 'question_text', 'question_hi', 'explanation', 'options', 'answer', 'subject', 'topic', 'category', 'tags', 'source_name'],
                'filterableAttributes' => ['exam_id', 'subject_id', 'category_id', 'topic_id', 'language', 'difficulty', 'is_active', 'status'],
                'sortableAttributes' => ['id', 'created_at', 'updated_at'],
                'rankingRules' => ['words', 'typo', 'proximity', 'attribute', 'sort', 'exactness'],
                'typoTolerance' => [
                    'enabled' => true,
                    'minWordSizeForTypos' => [
                        'oneTypo' => 3,
                        'twoTypos' => 6,
                    ],
                ],
            ],
            TaxonomyQuestion::class => [
                'searchableAttributes' => ['question', 'question_text', 'question_hi', 'explanation', 'options', 'answer', 'subject', 'topic', 'category', 'source_name'],
                'filterableAttributes' => ['exam_id', 'subject_id', 'category_id', 'topic_id', 'language', 'difficulty', 'is_active', 'status'],
                'sortableAttributes' => ['id', 'created_at', 'updated_at'],
                'rankingRules' => ['words', 'typo', 'proximity', 'attribute', 'sort', 'exactness'],
                'typoTolerance' => [
                    'enabled' => true,
                    'minWordSizeForTypos' => [
                        'oneTypo' => 3,
                        'twoTypos' => 6,
                    ],
                ],
            ],
        ],
    ],
    'typesense' => [
        'client-settings' => [
            'api_key' => env('TYPESENSE_API_KEY'),
            'nodes' => [
                [
                    'host' => env('TYPESENSE_HOST', 'localhost'),
                    'port' => env('TYPESENSE_PORT', '8108'),
                    'path' => env('TYPESENSE_PATH', ''),
                    'protocol' => env('TYPESENSE_PROTOCOL', 'http'),
                ],
            ],
            'nearest_node' => null,
            'connection_timeout_seconds' => 2,
            'healthcheck_interval_seconds' => 30,
            'num_retries' => 3,
            'retry_interval_seconds' => 1,
        ],
        'model-settings' => [
            Question::class => [
                'collection-schema' => [
                    'fields' => [
                        ['name' => 'id', 'type' => 'string'],
                        ['name' => 'question', 'type' => 'string'],
                        ['name' => 'question_text', 'type' => 'string'],
                        ['name' => 'question_hi', 'type' => 'string', 'optional' => true],
                        ['name' => 'explanation', 'type' => 'string', 'optional' => true],
                        ['name' => 'options', 'type' => 'string[]', 'optional' => true],
                        ['name' => 'answer', 'type' => 'string', 'optional' => true],
                        ['name' => 'subject', 'type' => 'string', 'optional' => true],
                        ['name' => 'topic', 'type' => 'string', 'optional' => true],
                        ['name' => 'category', 'type' => 'string', 'optional' => true],
                        ['name' => 'tags', 'type' => 'string[]', 'optional' => true],
                        ['name' => 'source_name', 'type' => 'string', 'optional' => true],
                        ['name' => 'exam_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'subject_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'category_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'topic_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'language', 'type' => 'string', 'optional' => true],
                        ['name' => 'difficulty', 'type' => 'string', 'optional' => true],
                        ['name' => 'is_active', 'type' => 'bool', 'optional' => true],
                        ['name' => 'status', 'type' => 'string', 'optional' => true],
                        ['name' => 'created_at', 'type' => 'string', 'optional' => true],
                        ['name' => 'updated_at', 'type' => 'string', 'optional' => true],
                    ],
                    'default_sorting_field' => 'id',
                    'token_separators' => ['-'],
                    'symbols_to_index' => ['+', '#'],
                ],
                'search-parameters' => [
                    'query_by' => 'question,question_text,question_hi,explanation,options,answer,subject,topic,category,source_name',
                    'num_typos' => 2,
                    'typo_tokens_threshold' => 1,
                ],
            ],
            TaxonomyQuestion::class => [
                'collection-schema' => [
                    'fields' => [
                        ['name' => 'id', 'type' => 'string'],
                        ['name' => 'question', 'type' => 'string'],
                        ['name' => 'question_text', 'type' => 'string'],
                        ['name' => 'question_hi', 'type' => 'string', 'optional' => true],
                        ['name' => 'explanation', 'type' => 'string', 'optional' => true],
                        ['name' => 'options', 'type' => 'string[]', 'optional' => true],
                        ['name' => 'answer', 'type' => 'string', 'optional' => true],
                        ['name' => 'subject', 'type' => 'string', 'optional' => true],
                        ['name' => 'topic', 'type' => 'string', 'optional' => true],
                        ['name' => 'category', 'type' => 'string', 'optional' => true],
                        ['name' => 'source_name', 'type' => 'string', 'optional' => true],
                        ['name' => 'exam_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'subject_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'category_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'topic_id', 'type' => 'int32', 'optional' => true],
                        ['name' => 'language', 'type' => 'string', 'optional' => true],
                        ['name' => 'difficulty', 'type' => 'string', 'optional' => true],
                        ['name' => 'is_active', 'type' => 'bool', 'optional' => true],
                        ['name' => 'status', 'type' => 'string', 'optional' => true],
                        ['name' => 'created_at', 'type' => 'string', 'optional' => true],
                        ['name' => 'updated_at', 'type' => 'string', 'optional' => true],
                    ],
                    'default_sorting_field' => 'id',
                    'token_separators' => ['-'],
                    'symbols_to_index' => ['+', '#'],
                ],
                'search-parameters' => [
                    'query_by' => 'question,question_text,question_hi,explanation,options,answer,subject,topic,category,source_name',
                    'num_typos' => 2,
                    'typo_tokens_threshold' => 1,
                ],
            ],
        ],
    ],
];
