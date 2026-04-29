<?php

namespace App\Services;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomySubject;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TaxonomyRuleBookSyncService
{
    public function sync(string $documentXmlPath, string $examSlug = 'hssc-group-d', bool $prune = false): array
    {
        $masterTopics = $this->parseDocument($documentXmlPath);

        if ($masterTopics === []) {
            throw new RuntimeException('No master topics could be parsed from the rule book.');
        }

        $subjects = $this->applyManualCategoryOverrides(
            $this->groupMasterTopicsBySubject($masterTopics)
        );

        return DB::transaction(function () use ($subjects, $examSlug, $prune) {
            $exam = TaxonomyExam::query()->firstOrCreate(
                ['slug' => $examSlug],
                [
                    'name' => 'HSSC GROUP D',
                    'description' => 'Separate taxonomy workspace for the new student-specific hierarchy.',
                    'is_active' => true,
                ]
            );

            $subjectIds = [];
            $masterTopicIds = [];
            $categoryIds = [];

            foreach ($subjects as $subjectIndex => $subjectPayload) {
                $subject = TaxonomySubject::query()->updateOrCreate(
                    [
                        'taxonomy_exam_id' => $exam->id,
                        'slug' => $subjectPayload['slug'],
                    ],
                    [
                        'name' => $subjectPayload['name'],
                        'description' => $subjectPayload['description'],
                        'is_active' => true,
                    ]
                );

                $subjectIds[] = $subject->id;

                foreach ($subjectPayload['master_topics'] as $masterIndex => $masterPayload) {
                    $masterTopic = TaxonomyMasterTopic::query()->updateOrCreate(
                        [
                            'taxonomy_subject_id' => $subject->id,
                            'slug' => $masterPayload['slug'],
                        ],
                        [
                            'name' => $masterPayload['name'],
                            'description' => $masterPayload['description'],
                            'sort_order' => $masterIndex + 1,
                            'is_active' => true,
                        ]
                    );

                    $masterTopicIds[] = $masterTopic->id;

                    foreach ($masterPayload['categories'] as $categoryIndex => $categoryPayload) {
                        $categoryTopic = TaxonomyCategoryTopic::query()->updateOrCreate(
                            ['slug' => $categoryPayload['slug']],
                            [
                                'taxonomy_master_topic_id' => $masterTopic->id,
                                'name' => $categoryPayload['name'],
                                'description' => $categoryPayload['description'],
                                'pattern_description' => $categoryPayload['pattern_description'],
                                'sort_order' => $categoryIndex + 1,
                                'is_uc' => $categoryPayload['is_uc'],
                                'is_active' => true,
                            ]
                        );

                        $categoryIds[] = $categoryTopic->id;
                    }
                }
            }

            if ($prune) {
                TaxonomyCategoryTopic::query()
                    ->whereHas('masterTopic.subject', fn ($query) => $query->where('taxonomy_exam_id', $exam->id))
                    ->when($categoryIds !== [], fn ($query) => $query->whereKeyNot($categoryIds))
                    ->delete();

                TaxonomyMasterTopic::query()
                    ->whereHas('subject', fn ($query) => $query->where('taxonomy_exam_id', $exam->id))
                    ->when($masterTopicIds !== [], fn ($query) => $query->whereKeyNot($masterTopicIds))
                    ->delete();

                TaxonomySubject::query()
                    ->where('taxonomy_exam_id', $exam->id)
                    ->when($subjectIds !== [], fn ($query) => $query->whereKeyNot($subjectIds))
                    ->delete();
            }

            return [
                'exam' => $exam->name,
                'subjects' => count($subjects),
                'master_topics' => count($masterTopicIds),
                'category_topics' => count($categoryIds),
            ];
        });
    }

    /**
     * @return array<int, array{name:string, slug:string, description:?string, categories:array<int, array{name:string, slug:string, description:?string, pattern_description:?string, is_uc:bool}>}>
     */
    protected function parseDocument(string $documentXmlPath): array
    {
        if (! is_file($documentXmlPath)) {
            throw new RuntimeException(sprintf('Rule book document XML not found at [%s].', $documentXmlPath));
        }

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->load($documentXmlPath);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphs = [];

        foreach ($xpath->query('//w:p') as $paragraphNode) {
            if (! $paragraphNode instanceof DOMElement) {
                continue;
            }

            $paragraph = $this->normalizeParagraph($this->extractParagraphText($paragraphNode, $xpath));

            foreach ($this->splitLogicalParagraphs($paragraph) as $logicalParagraph) {
                if ($logicalParagraph !== '') {
                    $paragraphs[] = $logicalParagraph;
                }
            }
        }

        $masterTopics = [];
        $currentMaster = null;
        $currentCategory = null;
        $collectingPattern = false;

        foreach ($paragraphs as $paragraph) {
            $marker = trim($paragraph, "* \t\n\r\0\x0B");

            if (preg_match('/^MASTER TOPIC:\s*(.+)$/u', $marker, $matches)) {
                $this->pushCurrentCategory($currentMaster, $currentCategory);
                $this->pushCurrentMaster($masterTopics, $currentMaster);

                $currentMaster = [
                    'name' => $this->cleanFieldValue($matches[1]),
                    'slug' => null,
                    'description' => 'Imported from the HSSC Group D category rule book.',
                    'categories' => [],
                ];
                $currentCategory = null;
                $collectingPattern = false;

                continue;
            }

            if (! $currentMaster) {
                continue;
            }

            if (preg_match('/^Category ID:\s*(.+)$/u', $marker, $matches)) {
                $this->pushCurrentCategory($currentMaster, $currentCategory);

                $currentCategory = [
                    'slug' => $this->normalizeSlugValue($matches[1]),
                    'name' => null,
                    'description' => null,
                    'pattern_description' => null,
                    'is_uc' => false,
                ];
                $collectingPattern = false;

                continue;
            }

            if (! $currentCategory) {
                continue;
            }

            if (preg_match('/^Category Name:\s*(.+)$/u', $marker, $matches)) {
                $currentCategory['name'] = $this->cleanFieldValue($matches[1]);

                continue;
            }

            if (preg_match('/^Category Description:\s*(.+)$/us', $marker, $matches)) {
                $currentCategory['description'] = $this->cleanFieldValue($matches[1]);

                continue;
            }

            if (preg_match('/^Pattern Description:\s*(.*)$/us', $marker, $matches)) {
                $currentCategory['pattern_description'] = $this->cleanPatternValue($matches[1]);
                $collectingPattern = true;

                continue;
            }

            if (preg_match('/^Master Topic:\s*(.+)$/u', $marker, $matches)) {
                $currentMaster['name'] = $this->cleanFieldValue($matches[1]);

                continue;
            }

            if ($collectingPattern) {
                if (preg_match('/^Category \d+$/u', $marker)) {
                    continue;
                }

                $currentCategory['pattern_description'] = trim(implode("\n", array_filter([
                    $currentCategory['pattern_description'],
                    $this->cleanPatternValue($marker),
                ])));
            }
        }

        $this->pushCurrentCategory($currentMaster, $currentCategory);
        $this->pushCurrentMaster($masterTopics, $currentMaster);

        foreach ($masterTopics as &$masterTopic) {
            $masterTopic['slug'] = $this->deriveMasterSlug($masterTopic['categories'], $masterTopic['name']);
        }

        return $masterTopics;
    }

    protected function extractParagraphText(DOMElement $paragraphNode, DOMXPath $xpath): string
    {
        $buffer = '';

        foreach ($xpath->query('.//w:t | .//w:br | .//w:cr | .//w:noBreakHyphen | .//w:tab', $paragraphNode) as $node) {
            if (! $node instanceof \DOMNode) {
                continue;
            }

            $localName = $node->localName;

            if ($localName === 't') {
                $buffer .= $node->textContent;
            } elseif (in_array($localName, ['br', 'cr'], true)) {
                $buffer .= "\n";
            } elseif ($localName === 'noBreakHyphen') {
                $buffer .= '-';
            } elseif ($localName === 'tab') {
                $buffer .= ' ';
            }
        }

        return $buffer;
    }

    protected function normalizeParagraph(string $text): string
    {
        $text = str_replace("\xc2\xa0", ' ', $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace("/\n{2,}/u", "\n", $text) ?? $text;
        $text = preg_replace("/ *\n */u", "\n", $text) ?? $text;

        return trim($text);
    }

    protected function normalizeSlugValue(string $slug): string
    {
        $slug = str_replace('*', '', $slug);

        return trim(strtolower((string) preg_replace('/\s+/u', '', $slug)));
    }

    protected function cleanFieldValue(string $value): string
    {
        $value = str_replace('*', '', $value);

        return trim($this->normalizeParagraph($value));
    }

    protected function cleanPatternValue(string $value): string
    {
        $value = $this->cleanFieldValue($value);

        return (string) preg_replace('/\nCategory \d+$/u', '', $value);
    }

    /**
     * @return array<int, string>
     */
    protected function splitLogicalParagraphs(string $paragraph): array
    {
        if ($paragraph === '') {
            return [];
        }

        $paragraph = preg_replace('/(?<!^)(MASTER TOPIC:)/u', "\n$1", $paragraph) ?? $paragraph;
        $paragraph = preg_replace('/(?<!^)(Category \d+\s*Category ID:)/u', "\n$1", $paragraph) ?? $paragraph;
        $paragraph = preg_replace('/(?<!^)(Category ID:)/u', "\n$1", $paragraph) ?? $paragraph;
        $paragraph = preg_replace('/(?<!^)(Category Name:)/u', "\n$1", $paragraph) ?? $paragraph;
        $paragraph = preg_replace('/(?<!^)(Category Description:)/u', "\n$1", $paragraph) ?? $paragraph;
        $paragraph = preg_replace('/(?<!^)(Master Topic:)/u', "\n$1", $paragraph) ?? $paragraph;
        $paragraph = preg_replace('/(?<!^)(Pattern Description:)/u', "\n$1", $paragraph) ?? $paragraph;
        $paragraph = preg_replace('/(?<!^)(Category \d+$)/um', "\n$1", $paragraph) ?? $paragraph;

        return array_values(array_filter(array_map(
            fn (string $line): string => trim($line),
            preg_split("/\n+/u", $paragraph) ?: []
        )));
    }

    protected function pushCurrentCategory(?array &$currentMaster, ?array &$currentCategory): void
    {
        if (! $currentMaster || ! $currentCategory || blank($currentCategory['slug']) || blank($currentCategory['name'])) {
            $currentCategory = null;

            return;
        }

        $subject = $this->resolveSubjectFromCategorySlug($currentCategory['slug']);
        $currentCategory['is_uc'] = $subject['slug'] !== 'logical-reasoning'
            && (Str::endsWith($currentCategory['slug'], '-uc') || Str::startsWith($currentCategory['name'], 'UC_'));

        $currentMaster['categories'][] = $currentCategory;
        $currentCategory = null;
    }

    protected function pushCurrentMaster(array &$masterTopics, ?array &$currentMaster): void
    {
        if (! $currentMaster || $currentMaster['categories'] === []) {
            $currentMaster = null;

            return;
        }

        $masterTopics[] = $currentMaster;
        $currentMaster = null;
    }

    /**
     * @param  array<int, array{name:string, slug:string, description:?string, categories:array<int, array{name:string, slug:string, description:?string, pattern_description:?string, is_uc:bool}>}>  $masterTopics
     * @return array<int, array{name:string, slug:string, description:?string, master_topics:array<int, array{name:string, slug:string, description:?string, categories:array<int, array{name:string, slug:string, description:?string, pattern_description:?string, is_uc:bool}>}>}>
     */
    protected function groupMasterTopicsBySubject(array $masterTopics): array
    {
        $grouped = [];

        foreach ($masterTopics as $masterTopic) {
            $subject = $this->resolveSubjectFromCategorySlug($masterTopic['categories'][0]['slug']);

            if (! isset($grouped[$subject['slug']])) {
                $grouped[$subject['slug']] = [
                    'name' => $subject['name'],
                    'slug' => $subject['slug'],
                    'description' => $subject['description'],
                    'master_topics' => [],
                ];
            }

            $grouped[$subject['slug']]['master_topics'][] = $masterTopic;
        }

        return array_values($grouped);
    }

    /**
     * @param  array<int, array{name:string, slug:string, description:?string, master_topics:array<int, array{name:string, slug:string, description:?string, categories:array<int, array{name:string, slug:string, description:?string, pattern_description:?string, is_uc:bool}>}>}>  $subjects
     * @return array<int, array{name:string, slug:string, description:?string, master_topics:array<int, array{name:string, slug:string, description:?string, categories:array<int, array{name:string, slug:string, description:?string, pattern_description:?string, is_uc:bool}>}>}>
     */
    protected function applyManualCategoryOverrides(array $subjects): array
    {
        foreach ($subjects as &$subject) {
            if (($subject['slug'] ?? null) !== 'haryana-gk') {
                continue;
            }

            foreach ($subject['master_topics'] as &$masterTopic) {
                if (($masterTopic['name'] ?? null) !== 'हरियाणा स्टेटिक जी.के.') {
                    continue;
                }

                $existingSlugs = array_column($masterTopic['categories'], 'slug');

                if (! in_array('gk-haryana-static-awards-honours', $existingSlugs, true)) {
                    $insertIndex = array_search('gk-haryana-static-uc', $existingSlugs, true);

                    $newCategory = [
                        'name' => 'हरियाणा पुरस्कार एवं सम्मान (खेल को छोड़कर)',
                        'slug' => 'gk-haryana-static-awards-honours',
                        'description' => 'हरियाणा में दिए जाने वाले गैर-खेल पुरस्कार, सम्मान और राज्य-स्तरीय अलंकरणों से संबंधित प्रश्न।',
                        'pattern_description' => "Core Pattern: The question asks about a non-sports award given by or in Haryana, its field, the recipient, or the year.\nCommon Variations:\n– Match award to field (e.g., non-sports awards like Haryana Gaurav Award, social service awards, etc.)\n– Identify the first recipient, or the year an award was instituted.\nExclusions:\n– Sports-related awards (Rani Lakshmi Bai Award, Bhim Award, etc.) -> gk-haryana-static-sports\n– Literature awards that are already covered under gk-haryana-static-literature; this category is for awards not covered under other Haryana static topics. Acts as a catch-all for Haryana-specific honours.",
                        'is_uc' => false,
                    ];

                    if ($insertIndex === false) {
                        $masterTopic['categories'][] = $newCategory;
                    } else {
                        array_splice($masterTopic['categories'], $insertIndex, 0, [$newCategory]);
                    }
                }
            }
        }

        return $subjects;
    }

    /**
     * @param  array<int, array{slug:string}>  $categories
     */
    protected function deriveMasterSlug(array $categories, string $fallbackName): string
    {
        $nameSlug = Str::slug($fallbackName);

        if (filled($nameSlug)) {
            return $nameSlug;
        }

        $slugs = array_values(array_filter(array_map(
            fn (array $category): string => $category['slug'],
            $categories
        )));

        if ($slugs === []) {
            return Str::slug($fallbackName) ?: 'master-topic';
        }

        if (count($slugs) === 1) {
            return $slugs[0];
        }

        $segments = array_map(fn (string $slug): array => explode('-', $slug), $slugs);
        $shortestCount = min(array_map('count', $segments));
        $prefix = [];

        for ($index = 0; $index < $shortestCount; $index++) {
            $candidate = $segments[0][$index];

            foreach ($segments as $segmentSet) {
                if (($segmentSet[$index] ?? null) !== $candidate) {
                    return $prefix !== [] ? implode('-', $prefix) : (Str::slug($fallbackName) ?: $slugs[0]);
                }
            }

            $prefix[] = $candidate;
        }

        return $prefix !== [] ? implode('-', $prefix) : (Str::slug($fallbackName) ?: $slugs[0]);
    }

    /**
     * @return array{name:string, slug:string, description:string}
     */
    protected function resolveSubjectFromCategorySlug(string $slug): array
    {
        return match (true) {
            Str::startsWith($slug, 'math-') => [
                'name' => 'Mathematics',
                'slug' => 'mathematics',
                'description' => 'Combined mathematics subject including the earlier arithmetic maths section and all maths master topics above it.',
            ],
            Str::startsWith($slug, 'reasoning-') => [
                'name' => 'Logical Reasoning',
                'slug' => 'logical-reasoning',
                'description' => 'Reasoning taxonomy imported from the rule book, with UC preserved as its own master topic instead of a UC category.',
            ],
            Str::startsWith($slug, 'gk-haryana-') => [
                'name' => 'Haryana GK',
                'slug' => 'haryana-gk',
                'description' => 'Haryana-specific general knowledge taxonomy from the rule book.',
            ],
            Str::startsWith($slug, 'gk-') => [
                'name' => 'General Awareness',
                'slug' => 'general-awareness',
                'description' => 'General awareness taxonomy imported from the rule book, including the section previously labeled India GK.',
            ],
            Str::startsWith($slug, ['physics-', 'chem-', 'biology-', 'environment-']) => [
                'name' => 'General Science',
                'slug' => 'general-science',
                'description' => 'General science taxonomy covering physics, chemistry, biology, and environment.',
            ],
            Str::startsWith($slug, 'english-') => [
                'name' => 'English',
                'slug' => 'english',
                'description' => 'English taxonomy imported from the rule book.',
            ],
            Str::startsWith($slug, 'hindi-') => [
                'name' => 'Hindi',
                'slug' => 'hindi',
                'description' => 'Hindi taxonomy imported from the rule book.',
            ],
            default => throw new RuntimeException(sprintf('Unable to resolve subject from category slug [%s].', $slug)),
        };
    }
}
