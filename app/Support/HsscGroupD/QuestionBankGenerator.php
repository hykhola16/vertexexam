<?php

namespace App\Support\HsscGroupD;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyQuestion;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

class QuestionBankGenerator
{
    /**
     * @param  \Illuminate\Support\Collection<int, TaxonomyCategoryTopic>  $categories
     * @return array<int, array<string, mixed>>
     */
    public function build(TaxonomyExam $exam, Collection $categories): array
    {
        $rows = [];

        foreach ($categories as $category) {
            $subjectSlug = (string) $category->masterTopic?->subject?->slug;
            $categoryRows = match ($subjectSlug) {
                'mathematics' => $this->buildMathematicsRows($category),
                'logical-reasoning' => $this->buildReasoningRows($category),
                'english' => $this->buildEnglishRows($category),
                'hindi' => $this->buildHindiRows($category),
                'general-science' => $this->buildScienceRows($category),
                'general-awareness' => $this->buildGeneralAwarenessRows($category),
                'haryana-gk' => $this->buildHaryanaRows($category),
                default => throw new RuntimeException('Unsupported subject slug: '.$subjectSlug),
            };

            if (count($categoryRows) !== 10) {
                throw new RuntimeException('Every category must receive exactly 10 questions: '.$category->slug);
            }

            $rows = array_merge($rows, $categoryRows);
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fullMockBlueprints(TaxonomyExam $exam): array
    {
        $subjectIds = $exam->subjects->keyBy('slug');

        return [
            $this->fullMockInput($exam->id, 'HSSC Group D Full Mock 1', [
                $subjectIds['haryana-gk']->id => 25,
                $subjectIds['general-awareness']->id => 15,
                $subjectIds['general-science']->id => 15,
                $subjectIds['mathematics']->id => 15,
                $subjectIds['logical-reasoning']->id => 10,
                $subjectIds['english']->id => 10,
                $subjectIds['hindi']->id => 10,
            ]),
            $this->fullMockInput($exam->id, 'HSSC Group D Full Mock 2', [
                $subjectIds['haryana-gk']->id => 25,
                $subjectIds['general-awareness']->id => 15,
                $subjectIds['general-science']->id => 15,
                $subjectIds['mathematics']->id => 15,
                $subjectIds['logical-reasoning']->id => 10,
                $subjectIds['english']->id => 10,
                $subjectIds['hindi']->id => 10,
            ]),
            $this->fullMockInput($exam->id, 'HSSC Group D Full Mock 3', [
                $subjectIds['haryana-gk']->id => 25,
                $subjectIds['general-awareness']->id => 15,
                $subjectIds['general-science']->id => 15,
                $subjectIds['mathematics']->id => 15,
                $subjectIds['logical-reasoning']->id => 10,
                $subjectIds['english']->id => 10,
                $subjectIds['hindi']->id => 10,
            ]),
            $this->fullMockInput($exam->id, 'HSSC Group D Full Mock 4', [
                $subjectIds['haryana-gk']->id => 25,
                $subjectIds['general-awareness']->id => 15,
                $subjectIds['general-science']->id => 15,
                $subjectIds['mathematics']->id => 15,
                $subjectIds['logical-reasoning']->id => 10,
                $subjectIds['english']->id => 10,
                $subjectIds['hindi']->id => 10,
            ]),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function subjectMockBlueprints(TaxonomyExam $exam): array
    {
        $rows = [];

        foreach ($exam->subjects()->where('is_active', true)->orderBy('name')->get() as $subject) {
            for ($index = 1; $index <= 2; $index++) {
                $questionCount = in_array($subject->slug, ['english', 'hindi', 'logical-reasoning'], true) ? 20 : 25;

                $rows[] = [
                    'taxonomy_exam_id' => $exam->id,
                    'name' => sprintf('%s Subject Mock %d', $subject->name, $index),
                    'mock_type' => 'subject',
                    'total_questions' => $questionCount,
                    'duration_minutes' => max(20, $questionCount),
                    'order_mode' => 'random',
                    'mark_per_question' => 1,
                    'negative_mark_enabled' => false,
                    'comment' => 'Subject-wise seeded mock.',
                    'builder_state' => json_encode([
                        'subjects' => [[
                            'subject_id' => $subject->id,
                            'question_count' => $questionCount,
                            'difficulty' => $this->difficultySplit($questionCount),
                            'masters' => [],
                        ]],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function topicMockBlueprints(TaxonomyExam $exam): array
    {
        $rows = [];

        foreach ($exam->subjects()->with('masterTopics.categoryTopics')->where('is_active', true)->get() as $subject) {
            foreach ($subject->masterTopics->where('is_active', true) as $master) {
                if (Str::startsWith((string) $master->slug, 'uc-')) {
                    continue;
                }

                $activeCategories = $master->categoryTopics
                    ->where('is_active', true)
                    ->where('is_uc', false)
                    ->values();

                if ($activeCategories->isEmpty()) {
                    continue;
                }

                for ($index = 1; $index <= 2; $index++) {
                    $rows[] = [
                        'taxonomy_exam_id' => $exam->id,
                        'name' => sprintf('%s Topic Mock %d', $master->name, $index),
                        'mock_type' => 'topic',
                        'total_questions' => 10,
                        'duration_minutes' => 10,
                        'order_mode' => 'random',
                        'mark_per_question' => 1,
                        'negative_mark_enabled' => false,
                        'comment' => 'Master-topic-wise seeded mock.',
                        'builder_state' => json_encode([
                            'subjects' => [[
                                'subject_id' => $subject->id,
                                'question_count' => 10,
                                'difficulty' => $this->difficultySplit(10),
                                'masters' => [[
                                    'master_topic_id' => $master->id,
                                    'question_count' => 10,
                                    'categories' => [],
                                ]],
                            ]],
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array{name:string, duration_minutes:int, question_ids:array<int, int>, comment:?string, source_names:array<int, string>}>
     */
    public function pyqMockBlueprints(TaxonomyExam $exam): array
    {
        $questionIds = TaxonomyQuestion::query()
            ->whereHas('categoryTopic.masterTopic.subject', fn ($query) => $query->where('taxonomy_exam_id', $exam->id))
            ->orderBy('id')
            ->pluck('id')
            ->values()
            ->all();

        $chunks = array_chunk($questionIds, 100);
        $rows = [];

        for ($index = 0; $index < 4; $index++) {
            $rows[] = [
                'name' => 'HSSC Group D PYQ Mock '.($index + 1),
                'duration_minutes' => 105,
                'question_ids' => $chunks[$index] ?? array_slice($questionIds, $index * 100, 100),
                'comment' => 'Fixed-order PYQ-aligned seeded mock.',
                'source_names' => ['HSSC/SSC/CET PYQ-aligned structured bank'],
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, int>
     */
    protected function difficultySplit(int $totalQuestions): array
    {
        $easy = (int) floor($totalQuestions * 0.4);
        $medium = (int) floor($totalQuestions * 0.4);
        $hard = $totalQuestions - $easy - $medium;

        return [
            'easy' => $easy,
            'medium' => $medium,
            'hard' => $hard,
        ];
    }

    /**
     * @param  array<int, int>  $subjectCounts
     * @return array<string, mixed>
     */
    protected function fullMockInput(int $examId, string $name, array $subjectCounts): array
    {
        $subjects = [];
        $total = 0;

        foreach ($subjectCounts as $subjectId => $count) {
            $subjects[] = [
                'subject_id' => $subjectId,
                'question_count' => $count,
                'difficulty' => $this->difficultySplit($count),
                'masters' => [],
            ];
            $total += $count;
        }

        return [
            'taxonomy_exam_id' => $examId,
            'name' => $name,
            'mock_type' => 'full',
            'total_questions' => $total,
            'duration_minutes' => 105,
            'order_mode' => 'random',
            'mark_per_question' => 1,
            'negative_mark_enabled' => false,
            'comment' => 'Full-length seeded mock.',
            'builder_state' => json_encode([
                'subjects' => $subjects,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildGeneralAwarenessRows(TaxonomyCategoryTopic $category): array
    {
        $pairs = $this->generalAwarenessPairs($category->slug);

        return $this->buildPairRows($category, $pairs, 'english');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildScienceRows(TaxonomyCategoryTopic $category): array
    {
        $pairs = $this->sciencePairs($category->slug);

        return $this->buildPairRows($category, $pairs, 'english');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildHaryanaRows(TaxonomyCategoryTopic $category): array
    {
        $pairs = $this->haryanaPairs($category->slug);

        return $this->buildPairRows($category, $pairs, 'hindi');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildEnglishRows(TaxonomyCategoryTopic $category): array
    {
        return match ($category->slug) {
            'english-vocab-synonyms' => $this->buildWordPairRows($category, [
                ['abandon', 'forsake'],
                ['brisk', 'rapid'],
                ['candid', 'frank'],
                ['diligent', 'hardworking'],
                ['eager', 'keen'],
            ], 'synonym'),
            'english-vocab-antonyms' => $this->buildWordPairRows($category, [
                ['ancient', 'modern'],
                ['benevolent', 'cruel'],
                ['scarce', 'abundant'],
                ['expand', 'contract'],
                ['optimistic', 'pessimistic'],
            ], 'antonym'),
            'english-vocab-spelling' => $this->buildSpellingRows($category),
            'english-vocab-idioms-phrases' => $this->buildPairRows($category, [
                ['A blessing in disguise', 'a good thing that seemed bad at first'],
                ['Burn the midnight oil', 'study or work late into the night'],
            ], 'english'),
            'english-vocab-fill-blanks-vocab' => $this->buildEnglishVocabularyFillRows($category),
            'english-grammar-spot-error' => $this->buildEnglishGrammarRows($category, 'spot_error'),
            'english-grammar-fill-blanks-grammar' => $this->buildEnglishGrammarRows($category, 'fill_blank'),
            'english-grammar-sentence-improvement' => $this->buildEnglishGrammarRows($category, 'sentence_improvement'),
            'english-grammar-active-passive' => $this->buildEnglishGrammarRows($category, 'active_passive'),
            'english-grammar-direct-indirect' => $this->buildEnglishGrammarRows($category, 'direct_indirect'),
            'english-grammar-sentence-rearrangement' => $this->buildEnglishGrammarRows($category, 'rearrangement'),
            'english-grammar-tenses' => $this->buildEnglishGrammarRows($category, 'tenses'),
            default => throw new RuntimeException('Unhandled English category: '.$category->slug),
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildHindiRows(TaxonomyCategoryTopic $category): array
    {
        return match ($category->slug) {
            'hindi-voc-paryayvachi-vilom' => $this->buildHindiWordRows($category),
            'hindi-voc-tatsam-tadbhav' => $this->buildHindiTatsamRows($category),
            'hindi-voc-muhavre-lokoktiyan' => $this->buildPairRows($category, [
                ['आसमान सिर पर उठाना', 'बहुत शोर-शराबा करना'],
                ['नौ दो ग्यारह होना', 'भाग जाना'],
            ], 'hindi'),
            'hindi-lit-ras-alankar' => $this->buildPairRows($category, [
                ['श्रृंगार रस', 'प्रेम और सौन्दर्य की अभिव्यक्ति'],
                ['उपमा अलंकार', 'जहाँ उपमेय और उपमान की तुलना हो'],
            ], 'hindi'),
            'hindi-gra-varna' => $this->buildHindiGrammarRows($category, 'varna'),
            'hindi-gra-shabd-bhed' => $this->buildHindiGrammarRows($category, 'shabd_bhed'),
            'hindi-gra-vachan-ling-karak-kaal' => $this->buildHindiGrammarRows($category, 'vachan_ling'),
            'hindi-gra-sandhi-samas-upsarg-pratyay' => $this->buildHindiGrammarRows($category, 'sandhi'),
            'hindi-gra-vakya-sanshodhan' => $this->buildHindiGrammarRows($category, 'vakya'),
            default => throw new RuntimeException('Unhandled Hindi category: '.$category->slug),
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildReasoningRows(TaxonomyCategoryTopic $category): array
    {
        return match ($category->slug) {
            'reasoning-analogy' => $this->buildReasoningAnalogyRows($category),
            'reasoning-blood-relations' => $this->buildReasoningBloodRows($category),
            'reasoning-direction-distance' => $this->buildReasoningDirectionRows($category),
            'reasoning-coding-decoding' => $this->buildReasoningCodingRows($category),
            'reasoning-classification' => $this->buildReasoningClassificationRows($category),
            'reasoning-series' => $this->buildReasoningSeriesRows($category),
            'reasoning-syllogism' => $this->buildReasoningSyllogismRows($category),
            'reasoning-sitting-arrangement' => $this->buildReasoningArrangementRows($category),
            'reasoning-puzzles' => $this->buildReasoningPuzzleRows($category),
            'reasoning-clock-calendar' => $this->buildReasoningClockRows($category),
            'reasoning-mirror-water-images' => $this->buildReasoningMirrorRows($category),
            'reasoning-counting-figures' => $this->buildReasoningFigureRows($category),
            'reasoning-non-verbal-series' => $this->buildReasoningNonVerbalSeriesRows($category),
            'reasoning-order-ranking' => $this->buildReasoningRankingRows($category),
            'reasoning-statement-assumptions-conclusions' => $this->buildReasoningStatementRows($category),
            'reasoning-missing-characters' => $this->buildReasoningMissingRows($category),
            'reasoning-arithmetical-reasoning' => $this->buildReasoningArithmeticRows($category),
            'reasoning-decision-making' => $this->buildReasoningDecisionRows($category),
            'reasoning-cubes-dice' => $this->buildReasoningCubeRows($category),
            'reasoning-venn-diagrams' => $this->buildReasoningVennRows($category),
            'reasoning-data-sufficiency' => $this->buildReasoningDataSufficiencyRows($category),
            'reasoning-cause-effect' => $this->buildReasoningCauseRows($category),
            'reasoning-input-output' => $this->buildReasoningInputRows($category),
            'reasoning-paper-folding-cutting' => $this->buildReasoningPaperRows($category),
            'reasoning-embedded-figures' => $this->buildReasoningEmbeddedRows($category),
            'reasoning-non-verbal-analogy' => $this->buildReasoningNonVerbalAnalogyRows($category),
            'reasoning-non-verbal-classification' => $this->buildReasoningNonVerbalClassificationRows($category),
            'reasoning-uc' => throw new RuntimeException('UC reasoning category should not be seeded.'),
            default => throw new RuntimeException('Unhandled Reasoning category: '.$category->slug),
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildMathematicsRows(TaxonomyCategoryTopic $category): array
    {
        $slug = $category->slug;

        return match (true) {
            Str::startsWith($slug, 'math-hcf-lcm') => $this->buildMathHcfRows($category),
            Str::startsWith($slug, 'math-number-system') => $this->buildMathNumberSystemRows($category),
            Str::startsWith($slug, 'math-simplification') => $this->buildMathSimplificationRows($category),
            Str::startsWith($slug, 'math-surds-indices') => $this->buildMathSurdsRows($category),
            Str::startsWith($slug, 'math-algebra') => $this->buildMathAlgebraRows($category),
            Str::startsWith($slug, 'math-trigonometry') => $this->buildMathTrigonometryRows($category),
            Str::startsWith($slug, 'math-geometry') => $this->buildMathGeometryRows($category),
            Str::startsWith($slug, 'math-coordinate-geometry') => $this->buildMathCoordinateRows($category),
            Str::startsWith($slug, 'math-mensuration-2d') => $this->buildMathMensuration2dRows($category),
            Str::startsWith($slug, 'math-mensuration-3d') => $this->buildMathMensuration3dRows($category),
            Str::startsWith($slug, 'math-percentage') => $this->buildMathPercentageRows($category),
            Str::startsWith($slug, 'math-profit-loss') => $this->buildMathProfitLossRows($category),
            Str::startsWith($slug, 'math-discount') => $this->buildMathDiscountRows($category),
            Str::startsWith($slug, 'math-simple-interest') => $this->buildMathSimpleInterestRows($category),
            Str::startsWith($slug, 'math-compound-interest') => $this->buildMathCompoundInterestRows($category),
            Str::startsWith($slug, 'math-ratio-proportion') => $this->buildMathRatioRows($category),
            Str::startsWith($slug, 'math-mixture-alligation') => $this->buildMathMixtureRows($category),
            Str::startsWith($slug, 'math-partnership') => $this->buildMathPartnershipRows($category),
            Str::startsWith($slug, 'math-average') => $this->buildMathAverageRows($category),
            Str::startsWith($slug, 'math-time-work') => $this->buildMathTimeWorkRows($category),
            Str::startsWith($slug, 'math-pipe-cistern') => $this->buildMathPipeRows($category),
            Str::startsWith($slug, 'math-time-speed-distance') => $this->buildMathDistanceRows($category),
            Str::startsWith($slug, 'math-boat-stream') => $this->buildMathBoatRows($category),
            Str::startsWith($slug, 'math-race') => $this->buildMathRaceRows($category),
            Str::startsWith($slug, 'math-pc-') => $this->buildMathPermutationRows($category),
            Str::startsWith($slug, 'math-probability') => $this->buildMathProbabilityRows($category),
            Str::startsWith($slug, 'math-statistics') => $this->buildMathStatisticsRows($category),
            default => throw new RuntimeException('Unhandled Mathematics category: '.$slug),
        };
    }

    /**
     * @param  array<int, array{0:string,1:string}>  $pairs
     * @return array<int, array<string, mixed>>
     */
    protected function buildPairRows(TaxonomyCategoryTopic $category, array $pairs, string $language): array
    {
        if (count($pairs) < 2) {
            throw new RuntimeException('At least two factual pairs are required for '.$category->slug);
        }

        $rows = [];
        $difficulty = ['easy', 'easy', 'medium', 'medium', 'hard'];

        foreach (array_slice($pairs, 0, 2) as $pairIndex => $pair) {
            [$answer, $clue] = $pair;
            $other = $pairs[$pairIndex === 0 ? 1 : 0];

            $options1 = [$answer, $other[0], $answer.'?', $other[0].'?'];
            $rows[] = $this->makeLocalizedRow(
                $category,
                $language,
                $this->text($language, "Which of the following is best associated with {$clue}?"),
                $this->text($language, "{$clue} के साथ सबसे सही रूप से क्या जुड़ा है?"),
                $this->normalizeOptions($options1, $answer),
                $this->text($language, "{$answer} is the best known answer for {$clue}."),
                $this->text($language, "{$clue} के लिए {$answer} सही उत्तर है।"),
                $difficulty[0],
                $pairIndex * 5 + 1
            );

            $options2 = [$clue, $other[1], 'None of these', 'Both A and B'];
            $rows[] = $this->makeLocalizedRow(
                $category,
                $language,
                $this->text($language, "{$answer} is best known for which of the following?"),
                $this->text($language, "{$answer} किसके लिए सबसे अधिक जाना जाता है?"),
                $this->normalizeOptions($options2, $clue),
                $this->text($language, "{$answer} is identified with {$clue}."),
                $this->text($language, "{$answer} का सही संबंध {$clue} से है।"),
                $difficulty[1],
                $pairIndex * 5 + 2
            );

            $correctPair = "{$answer} - {$clue}";
            $wrongOne = "{$other[0]} - {$clue}";
            $wrongTwo = "{$answer} - {$other[1]}";
            $wrongThree = "{$other[0]} - {$other[1]}";
            $rows[] = $this->makeLocalizedRow(
                $category,
                $language,
                $this->text($language, 'Select the correctly matched pair.'),
                $this->text($language, 'सही मिलान वाला युग्म चुनिए।'),
                $this->normalizeOptions([$correctPair, $wrongOne, $wrongTwo, $wrongThree], $correctPair),
                $this->text($language, "The correct match is {$correctPair}."),
                $this->text($language, "सही युग्म {$correctPair} है।"),
                $difficulty[2],
                $pairIndex * 5 + 3
            );

            $statement = "{$answer} is associated with {$clue}.";
            $rows[] = $this->makeLocalizedRow(
                $category,
                $language,
                $this->text($language, 'Choose the correct statement.'),
                $this->text($language, 'सही कथन चुनिए।'),
                $this->normalizeOptions([
                    $statement,
                    "{$other[0]} is associated with {$clue}.",
                    "{$answer} is associated with {$other[1]}.",
                    "{$other[0]} is associated with {$other[1]}.",
                ], $statement),
                $this->text($language, $statement.' Hence it is correct.'),
                $this->text($language, $statement.' इसलिए यही सही है।'),
                $difficulty[3],
                $pairIndex * 5 + 4
            );

            $rows[] = $this->makeLocalizedRow(
                $category,
                $language,
                $this->text($language, "Fill in the blank: {$answer} is related to _____."),
                $this->text($language, "रिक्त स्थान भरिए: {$answer} का संबंध _____ से है।"),
                $this->normalizeOptions([$clue, $other[1], 'not related', 'cannot be said'], $clue),
                $this->text($language, "{$answer} is related to {$clue}."),
                $this->text($language, "{$answer} का संबंध {$clue} से है।"),
                $difficulty[4],
                $pairIndex * 5 + 5
            );
        }

        return $rows;
    }

    protected function text(string $language, string $text): string
    {
        return $language === 'hindi' ? $text : $text;
    }

    /**
     * @param  array<int, string>  $options
     * @return array{options:array<string,string>,correct_option:string}
     */
    protected function normalizeOptions(array $options, string $answer): array
    {
        $values = array_values(array_unique(array_map(fn ($value) => trim((string) $value), $options)));

        while (count($values) < 4) {
            $values[] = 'Option '.chr(65 + count($values));
        }

        $values = array_slice($values, 0, 4);
        $answerIndex = array_search($answer, $values, true);

        if ($answerIndex === false) {
            $values[0] = $answer;
            $answerIndex = 0;
        }

        return [
            'options' => [
                'A' => $values[0],
                'B' => $values[1],
                'C' => $values[2],
                'D' => $values[3],
            ],
            'correct_option' => chr(65 + (int) $answerIndex),
        ];
    }

    /**
     * @param  array{options:array<string,string>,correct_option:string}  $normalized
     * @return array<string, mixed>
     */
    protected function makeLocalizedRow(
        TaxonomyCategoryTopic $category,
        string $language,
        string $questionEn,
        string $questionHi,
        array $normalized,
        string $explanationEn,
        string $explanationHi,
        string $difficulty,
        int $sequence
    ): array {
        $source = 'HSSC/SSC/CET PYQ-aligned structured bank';
        $uid = strtoupper($category->slug).'-'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);

        return [
            'question_uid' => $uid,
            'question_text_en' => $language === 'hindi' ? null : $questionEn,
            'question_text_hi' => $language === 'hindi' ? $questionHi : null,
            'option_a_en' => $language === 'hindi' ? null : $normalized['options']['A'],
            'option_b_en' => $language === 'hindi' ? null : $normalized['options']['B'],
            'option_c_en' => $language === 'hindi' ? null : $normalized['options']['C'],
            'option_d_en' => $language === 'hindi' ? null : $normalized['options']['D'],
            'option_a_hi' => $language === 'hindi' ? $normalized['options']['A'] : null,
            'option_b_hi' => $language === 'hindi' ? $normalized['options']['B'] : null,
            'option_c_hi' => $language === 'hindi' ? $normalized['options']['C'] : null,
            'option_d_hi' => $language === 'hindi' ? $normalized['options']['D'] : null,
            'correct_option' => $normalized['correct_option'],
            'explanation_en' => $language === 'hindi' ? null : $explanationEn,
            'explanation_hi' => $language === 'hindi' ? $explanationHi : null,
            'category_slug' => $category->slug,
            'difficulty' => $difficulty,
            'source' => $source,
            'tag' => 'PYQ-aligned',
            'is_active' => true,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildWordPairRows(TaxonomyCategoryTopic $category, array $pairs, string $mode): array
    {
        $rows = [];
        $difficulty = ['easy', 'easy', 'medium', 'medium', 'hard'];
        $index = 1;

        foreach ($pairs as [$word, $match]) {
            $prompt = $mode === 'synonym'
                ? "Choose the word nearest in meaning to \"{$word}\"."
                : "Choose the word opposite in meaning to \"{$word}\".";

            $opts = [$match, $word, Str::upper($match), 'none'];
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                $prompt,
                $prompt,
                $this->normalizeOptions($opts, $match),
                "{$match} is the correct {$mode} for {$word}.",
                "{$match} is the correct {$mode} for {$word}.",
                $difficulty[($index - 1) % 5],
                $index
            );
            $index++;

            if ($index > 10) {
                break;
            }
        }

        while (count($rows) < 10) {
            $seed = $pairs[count($rows) % count($pairs)];
            [$word, $match] = $seed;
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                "In standard usage, the {$mode} of \"{$word}\" is:",
                '',
                $this->normalizeOptions([$match, ucfirst($word), "{$word}ly", 'none of these'], $match),
                "{$match} is the correct {$mode} of {$word}.",
                '',
                $difficulty[count($rows) % 5],
                count($rows) + 1
            );
        }

        return $rows;
    }

    protected function buildSpellingRows(TaxonomyCategoryTopic $category): array
    {
        $words = [
            ['accommodation', ['acommodation', 'accomodation', 'acomodation']],
            ['embarrass', ['embarass', 'embarras', 'embarasss']],
            ['questionnaire', ['questionaire', 'questionnair', 'questtionnaire']],
            ['privilege', ['privilage', 'priviledge', 'privelege']],
            ['maintenance', ['maintainance', 'maintnance', 'maintenence']],
        ];

        $rows = [];
        foreach ($words as $index => [$correct, $wrong]) {
            $options = array_merge([$correct], $wrong);
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                'Identify the correctly spelt word.',
                '',
                $this->normalizeOptions($options, $correct),
                "{$correct} is the correct spelling.",
                '',
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 1
            );
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                "Choose the correctly spelt form of \"{$correct}\".",
                '',
                $this->normalizeOptions([$correct, $wrong[0], $wrong[1], $wrong[2]], $correct),
                "{$correct} is correctly spelt.",
                '',
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 6
            );
        }

        return array_slice($rows, 0, 10);
    }

    protected function buildEnglishVocabularyFillRows(TaxonomyCategoryTopic $category): array
    {
        $items = [
            ['The drought made water ____ in the village.', 'scarce', ['plenty', 'rapid', 'active']],
            ['The principal praised the ____ student for completing every task on time.', 'diligent', ['fragile', 'casual', 'hollow']],
            ['Her remarks were so ____ that everyone appreciated her honesty.', 'candid', ['timid', 'vague', 'late']],
            ['The doctor advised him to remain ____ after the operation.', 'calm', ['fierce', 'rigid', 'harsh']],
            ['The team was ____ to finish the project before the deadline.', 'eager', ['dull', 'careless', 'silent']],
        ];

        $rows = [];
        foreach ($items as $index => [$question, $answer, $wrong]) {
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                $question,
                '',
                $this->normalizeOptions(array_merge([$answer], $wrong), $answer),
                "{$answer} fits the context of the sentence.",
                '',
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 1
            );
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                'Choose the most suitable word to complete the sentence: '.$question,
                '',
                $this->normalizeOptions(array_merge([$answer], array_reverse($wrong)), $answer),
                "{$answer} is the most suitable word in the sentence.",
                '',
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 6
            );
        }

        return array_slice($rows, 0, 10);
    }

    protected function buildEnglishGrammarRows(TaxonomyCategoryTopic $category, string $mode): array
    {
        $rows = [];
        $data = match ($mode) {
            'spot_error' => [
                ['Each of the boys have submitted their homework.', 'Each of the boys has submitted his homework.'],
                ['Neither Ram nor his friends was present.', 'Neither Ram nor his friends were present.'],
                ['She do not like noisy places.', 'She does not like noisy places.'],
                ['The news are surprising.', 'The news is surprising.'],
                ['One of my friends are a teacher.', 'One of my friends is a teacher.'],
            ],
            'fill_blank' => [
                ['She _____ to school every day.', 'goes', ['go', 'gone', 'going']],
                ['If I _____ time, I would help you.', 'had', ['have', 'has', 'having']],
                ['He has been waiting _____ two hours.', 'for', ['since', 'from', 'by']],
                ['The train arrived _____ time.', 'on', ['at', 'in', 'by']],
                ['Hardly had he come _____ it started raining.', 'when', ['than', 'then', 'that']],
            ],
            'sentence_improvement' => [
                ['He is senior than me.', 'He is senior to me.'],
                ['No sooner did I reach home when it rained.', 'No sooner did I reach home than it rained.'],
                ['She is one of the best player.', 'She is one of the best players.'],
                ['The furniture are expensive.', 'The furniture is expensive.'],
                ['He ordered for a taxi.', 'He ordered a taxi.'],
            ],
            'active_passive' => [
                ['The teacher praised the boy.', 'The boy was praised by the teacher.'],
                ['They will complete the work tomorrow.', 'The work will be completed tomorrow.'],
                ['Who wrote this letter?', 'By whom was this letter written?'],
                ['Open the window.', 'Let the window be opened.'],
                ['People speak English all over the world.', 'English is spoken all over the world.'],
            ],
            'direct_indirect' => [
                ['He said, "I am busy."', 'He said that he was busy.'],
                ['She said, "I have finished my work."', 'She said that she had finished her work.'],
                ['The teacher said to the boys, "Do not make a noise."', 'The teacher advised the boys not to make a noise.'],
                ['Ram said, "Can I help you?"', 'Ram asked whether he could help me.'],
                ['She said, "What a beautiful scene!"', 'She exclaimed that it was a very beautiful scene.'],
            ],
            'rearrangement' => [
                ['P: was reading  Q: when I called him  R: he  S: a book', 'RSPQ'],
                ['P: in the garden  Q: are playing  R: the children  S: happily', 'RQSP'],
                ['P: to the station  Q: left  R: early  S: he', 'SRQP'],
                ['P: a cup of tea  Q: she  R: made  S: for me', 'QRPS'],
                ['P: after dinner  Q: went for a walk  R: they  S: yesterday', 'RSPQ'],
            ],
            'tenses' => [
                ['By next month, she _____ here for ten years.', 'will have worked', ['has worked', 'worked', 'works']],
                ['When I reached the station, the train _____.', 'had left', ['left', 'has left', 'leaves']],
                ['He _____ in Delhi since 2018.', 'has lived', ['lived', 'is living', 'had lived']],
                ['Look! The child _____.', 'is crying', ['cried', 'has cried', 'cries']],
                ['If he had studied, he _____ the exam.', 'would have passed', ['will pass', 'passes', 'had passed']],
            ],
            default => throw new RuntimeException('Unhandled English grammar mode.'),
        };

        foreach ($data as $index => $item) {
            if ($mode === 'fill_blank' || $mode === 'tenses') {
                [$question, $answer, $wrong] = $item;
                $rows[] = $this->makeLocalizedRow(
                    $category,
                    'english',
                    $question,
                    '',
                    $this->normalizeOptions(array_merge([$answer], $wrong), $answer),
                    "{$answer} is grammatically correct in the sentence.",
                    '',
                    $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                    $index + 1
                );
                $rows[] = $this->makeLocalizedRow(
                    $category,
                    'english',
                    'Choose the correct option: '.$question,
                    '',
                    $this->normalizeOptions(array_merge([$answer], array_reverse($wrong)), $answer),
                    "{$answer} correctly completes the sentence.",
                    '',
                    $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                    $index + 6
                );
                continue;
            }

            if ($mode === 'rearrangement') {
                [$parts, $answer] = $item;
                $options = [$answer, 'RPQS', 'RQPS', 'QPRS'];
                $rows[] = $this->makeLocalizedRow(
                    $category,
                    'english',
                    'Arrange the parts into a meaningful sentence: '.$parts,
                    '',
                    $this->normalizeOptions($options, $answer),
                    "{$answer} is the correct order.",
                    '',
                    $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                    $index + 1
                );
                $rows[] = $this->makeLocalizedRow(
                    $category,
                    'english',
                    'Select the correct sequence for: '.$parts,
                    '',
                    $this->normalizeOptions([$answer, 'PRSQ', 'QSPR', 'SPQR'], $answer),
                    "{$answer} forms the meaningful sentence.",
                    '',
                    $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                    $index + 6
                );
                continue;
            }

            [$wrongSentence, $correctSentence] = $item;
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                $mode === 'spot_error' ? 'Choose the correct sentence.' : 'Improve the sentence: '.$wrongSentence,
                '',
                $this->normalizeOptions([$correctSentence, $wrongSentence, Str::upper($wrongSentence), 'No improvement'], $correctSentence),
                $correctSentence.' is correct.',
                '',
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 1
            );
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                $mode === 'active_passive'
                    ? 'Choose the correct passive/active form.'
                    : ($mode === 'direct_indirect' ? 'Choose the correct indirect/direct narration.' : 'Select the best corrected form.'),
                '',
                $this->normalizeOptions([$correctSentence, $wrongSentence, 'Both are correct', 'Cannot be determined'], $correctSentence),
                $correctSentence.' is the grammatically correct form.',
                '',
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 6
            );
        }

        return array_slice($rows, 0, 10);
    }

    protected function buildHindiWordRows(TaxonomyCategoryTopic $category): array
    {
        $pairs = [
            ['अग्नि', 'आग'],
            ['आनंद', 'खुशी'],
            ['अंधकार', 'प्रकाश'],
            ['शीत', 'उष्ण'],
            ['लाभ', 'हानि'],
        ];
        $rows = [];
        foreach ($pairs as $index => [$word, $match]) {
            $isAntonym = $index >= 2;
            $question = $isAntonym
                ? "\"{$word}\" का विलोम शब्द चुनिए।"
                : "\"{$word}\" का पर्यायवाची शब्द चुनिए।";
            $rows[] = $this->makeLocalizedRow(
                $category,
                'hindi',
                '',
                $question,
                $this->normalizeOptions([$match, $word, 'वृक्ष', 'नगर'], $match),
                '',
                "{$match} सही उत्तर है।",
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 1
            );
            $rows[] = $this->makeLocalizedRow(
                $category,
                'hindi',
                '',
                "सही शब्द चुनिए: {$word} - ?",
                $this->normalizeOptions([$match, 'आलस', 'पर्वत', $word], $match),
                '',
                "{$word} के लिए {$match} सही है।",
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 6
            );
        }

        return array_slice($rows, 0, 10);
    }

    protected function buildHindiTatsamRows(TaxonomyCategoryTopic $category): array
    {
        $pairs = [
            ['अग्नि', 'आग'],
            ['नयन', 'आंख'],
            ['कर्ण', 'कान'],
            ['दन्त', 'दांत'],
            ['गृह', 'घर'],
        ];

        $rows = [];
        foreach ($pairs as $index => [$tatsam, $tadbhav]) {
            $rows[] = $this->makeLocalizedRow(
                $category,
                'hindi',
                '',
                "\"{$tatsam}\" का तद्भव शब्द चुनिए।",
                $this->normalizeOptions([$tadbhav, $tatsam, 'वृक्ष', 'सूर्य'], $tadbhav),
                '',
                "{$tatsam} का तद्भव {$tadbhav} है।",
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 1
            );
            $rows[] = $this->makeLocalizedRow(
                $category,
                'hindi',
                '',
                "\"{$tadbhav}\" का तत्सम शब्द चुनिए।",
                $this->normalizeOptions([$tatsam, $tadbhav, 'कपाट', 'नदी'], $tatsam),
                '',
                "{$tadbhav} का तत्सम {$tatsam} है।",
                $index < 2 ? 'easy' : ($index < 4 ? 'medium' : 'hard'),
                $index + 6
            );
        }

        return array_slice($rows, 0, 10);
    }

    protected function buildHindiGrammarRows(TaxonomyCategoryTopic $category, string $mode): array
    {
        $data = match ($mode) {
            'varna' => [
                ['क', 'व्यंजन'],
                ['अ', 'स्वर'],
                ['ट', 'मूर्धन्य'],
                ['प', 'ओष्ठ्य'],
                ['च', 'तालव्य'],
            ],
            'shabd_bhed' => [
                ['राम', 'संज्ञा'],
                ['वह', 'सर्वनाम'],
                ['सुन्दर', 'विशेषण'],
                ['धीरे', 'क्रियाविशेषण'],
                ['दौड़ना', 'क्रिया'],
            ],
            'vachan_ling' => [
                ['लड़का', 'पुल्लिंग'],
                ['लड़कियाँ', 'बहुवचन'],
                ['गाय', 'स्त्रीलिंग'],
                ['से', 'करण कारक'],
                ['जाता है', 'वर्तमान काल'],
            ],
            'sandhi' => [
                ['विद्या + आलय', 'विद्यालय'],
                ['राज + पुत्र', 'राजपुत्र'],
                ['अनु + करण', 'अनुकरण'],
                ['फल + दार', 'फलदार'],
                ['जल + पान', 'जलपान'],
            ],
            'vakya' => [
                ['मैं विद्यालय जाता हूँ।', 'शुद्ध वाक्य'],
                ['राम और श्याम बाजार गए।', 'संयुक्त वाक्य'],
                ['वह कल आएगा।', 'भविष्य काल'],
                ['कृपया बैठिए।', 'आज्ञार्थक वाक्य'],
                ['क्या तुमने भोजन किया?', 'प्रश्नवाचक वाक्य'],
            ],
            default => throw new RuntimeException('Unhandled Hindi grammar mode'),
        };

        return $this->buildPairRows($category, $data, 'hindi');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildMathHcfRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $a = 12 + $i * 2;
            $b = 18 + $i * 3;
            $hcf = $this->hcf($a, $b);
            $lcm = (int) (($a * $b) / $hcf);
            $slug = $category->slug;

            if (Str::contains($slug, 'numbers')) {
                $question = "The LCM of {$a} and {$b} is:";
                $answer = (string) $lcm;
                $explanation = "LCM of {$a} and {$b} = ({$a} × {$b}) / HCF = {$lcm}.";
            } elseif (Str::contains($slug, 'fractions')) {
                $question = "The HCF of fractions {$a}/".($a + 2).' and '.$b.'/'.($b + 3).' is:';
                $answer = $this->fractionToString($this->hcf($a, $b), $this->lcm($a + 2, $b + 3));
                $explanation = 'HCF of fractions = HCF of numerators / LCM of denominators.';
            } elseif (Str::contains($slug, 'remainder')) {
                $question = 'What is the greatest number that divides '.($a * 5 + 1).' and '.($b * 5 + 1).' leaving remainder 1 in each case?';
                $answer = (string) $this->hcf($a * 5, $b * 5);
                $explanation = 'Subtract the common remainder and take the HCF.';
            } else {
                $question = "Two bells ring at intervals of {$a} and {$b} seconds. If they ring together now, after how many seconds will they ring together again?";
                $answer = (string) $lcm;
                $explanation = 'The bells ring together again after the LCM of the intervals.';
            }

            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                $question,
                '',
                $this->normalizeOptions([$answer, (string) ($lcm + 6), (string) max(1, $hcf), (string) ($lcm - 6)], $answer),
                $explanation,
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }

        return $rows;
    }

    protected function buildMathNumberSystemRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $n = 120 + $i * 7;
            $slug = $category->slug;
            if (Str::contains($slug, 'divisibility')) {
                $question = "Which of the following numbers is divisible by 9?";
                $answer = (string) (108 + $i * 9);
                $options = [$answer, (string) (107 + $i * 9), (string) (110 + $i * 9), (string) (112 + $i * 9)];
                $explanation = 'A number is divisible by 9 if the sum of its digits is divisible by 9.';
            } elseif (Str::contains($slug, 'remainder')) {
                $question = "What is the remainder when {$n} is divided by 7?";
                $answer = (string) ($n % 7);
                $options = [$answer, (string) (($n + 1) % 7), (string) (($n + 2) % 7), (string) (($n + 3) % 7)];
                $explanation = "{$n} = 7 × ".intdiv($n, 7).' + '.($n % 7).'.';
            } elseif (Str::contains($slug, 'unit-digit')) {
                $question = 'What is the unit digit of '.($i + 2).'^'.($i + 5).'?';
                $answer = (string) $this->unitDigit($i + 2, $i + 5);
                $options = [$answer, '0', '5', '8'];
                $explanation = 'Use the repeating cycle of unit digits.';
            } elseif (Str::contains($slug, 'trailing-zeros')) {
                $m = 10 + $i;
                $question = "How many trailing zeros are there in {$m}!?";
                $answer = (string) $this->trailingZeros($m);
                $options = [$answer, (string) max(0, $this->trailingZeros($m) - 1), (string) ($this->trailingZeros($m) + 1), (string) ($this->trailingZeros($m) + 2)];
                $explanation = 'Count the factors of 5 in the factorial.';
            } elseif (Str::contains($slug, 'factors')) {
                $value = 36 + $i;
                $answer = (string) $this->countFactors($value);
                $question = "How many factors does {$value} have?";
                $options = [$answer, (string) ($this->countFactors($value) + 1), (string) max(1, $this->countFactors($value) - 1), (string) ($this->countFactors($value) + 2)];
                $explanation = 'Prime-factorise the number and use the product of (power + 1).';
            } elseif (Str::contains($slug, 'digit-properties')) {
                $x = 23 + $i;
                $question = 'The sum of digits of '.($x * 11).' is:';
                $answer = (string) array_sum(str_split((string) ($x * 11)));
                $options = [$answer, (string) ((int) $answer + 1), (string) ((int) $answer + 2), (string) max(1, (int) $answer - 1)];
                $explanation = 'Add the digits after multiplication.';
            } elseif (Str::contains($slug, 'classification')) {
                $question = 'Which of the following is a prime number?';
                $answer = (string) (29 + ($i % 2) * 2);
                $options = [$answer, '21', '27', '35'];
                $explanation = $answer.' has exactly two factors, 1 and itself.';
            } else {
                $a = 3 + $i;
                $d = 2;
                $nTerms = 5;
                $sum = ($nTerms * (2 * $a + ($nTerms - 1) * $d)) / 2;
                $question = "Find the sum of first {$nTerms} terms of an AP with first term {$a} and common difference {$d}.";
                $answer = (string) $sum;
                $options = [$answer, (string) ($sum + 5), (string) ($sum - 5), (string) ($sum + 10)];
                $explanation = 'Use S = n/2 [2a + (n-1)d].';
            }

            $rows[] = $this->makeLocalizedRow($category, 'english', $question, '', $this->normalizeOptions($options, $answer), $explanation, '', $this->difficultyByIndex($i), $i + 1);
        }

        return $rows;
    }

    protected function buildMathSimplificationRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            if (Str::contains($category->slug, 'bodmas')) {
                $question = 'Simplify: '.(10 + $i).' + '.(4 + $i).' × 2';
                $answer = (string) ((10 + $i) + (4 + $i) * 2);
                $explanation = 'Apply multiplication before addition.';
            } elseif (Str::contains($category->slug, 'recurring-decimal')) {
                $question = 'Convert 0.'.str_repeat('3', 1 + ($i % 2)).' into a fraction.';
                $answer = ($i % 2 === 0) ? '1/3' : '1/3';
                $explanation = '0.333... = 1/3.';
            } else {
                $question = 'The approximate square root of '.(144 + $i * 25).' is:';
                $answer = (string) sqrt(144 + $i * 25);
                $explanation = 'Use the nearest perfect square.';
            }

            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                $question,
                '',
                $this->normalizeOptions([$answer, (string) ((int) $answer + 2), (string) max(1, (int) $answer - 2), (string) ((int) $answer + 4)], $answer),
                $explanation,
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }

        return $rows;
    }

    protected function buildMathSurdsRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            if (Str::contains($category->slug, 'laws-of-indices')) {
                $question = 'Evaluate: 2^'.($i + 2).' × 2^3';
                $answer = (string) (2 ** ($i + 5));
                $explanation = 'Add the powers when the bases are the same.';
            } elseif (Str::contains($category->slug, 'surds-operations')) {
                $question = 'Simplify: √'.(16 + $i * 4);
                $answer = (string) sqrt(16 + $i * 4);
                $explanation = 'Take the principal square root.';
            } elseif (Str::contains($category->slug, 'square-root-of-surds')) {
                $question = 'Find √49.';
                $answer = '7';
                $explanation = '7 × 7 = 49.';
            } else {
                $question = 'Which is greater: √50 or 7?';
                $answer = '√50';
                $explanation = '√50 ≈ 7.07, so it is greater than 7.';
            }

            $rows[] = $this->makeLocalizedRow($category, 'english', $question, '', $this->normalizeOptions([$answer, '6', '7', '8'], $answer), $explanation, '', $this->difficultyByIndex($i), $i + 1);
        }

        return $rows;
    }

    protected function buildMathAlgebraRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            if (Str::contains($category->slug, 'identities')) {
                $x = $i + 2;
                $question = "Evaluate (a + b)^2 for a = {$x}, b = 1.";
                $answer = (string) (($x + 1) ** 2);
                $explanation = '(a + b)^2 = a^2 + 2ab + b^2.';
            } elseif (Str::contains($category->slug, 'one-variable')) {
                $x = $i + 2;
                $question = "Solve: x + {$x} = ".($x + 7);
                $answer = '7';
                $explanation = "x = ".($x + 7)." - {$x} = 7.";
            } elseif (Str::contains($category->slug, 'two-variables')) {
                $question = 'If x + y = 8 and x - y = 2, then x =';
                $answer = '5';
                $explanation = 'Add both equations: 2x = 10, so x = 5.';
            } elseif (Str::contains($category->slug, 'quadratic')) {
                $question = 'What are the roots of x² - 5x + 6 = 0?';
                $answer = '2 and 3';
                $explanation = 'Factorise: (x-2)(x-3)=0.';
            } else {
                $question = 'Simplify: (x² - 1)/(x - 1)';
                $answer = 'x + 1';
                $explanation = 'x² - 1 = (x - 1)(x + 1).';
            }

            $rows[] = $this->makeLocalizedRow($category, 'english', $question, '', $this->normalizeOptions([$answer, 'x - 1', '2x', '1'], $answer), $explanation, '', $this->difficultyByIndex($i), $i + 1);
        }

        return $rows;
    }

    protected function buildMathTrigonometryRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            if (Str::contains($category->slug, 'ratios-identities')) {
                $question = 'The value of sin 30° is:';
                $answer = '1/2';
                $explanation = 'sin 30° = 1/2.';
            } elseif (Str::contains($category->slug, 'equations')) {
                $question = 'Solve for 0° ≤ θ ≤ 90°: sin θ = 1/2.';
                $answer = '30°';
                $explanation = 'sin 30° = 1/2.';
            } elseif (Str::contains($category->slug, 'height-distance')) {
                $question = 'If the angle of elevation of the top of a tower is 45° and the distance from the tower is 20 m, the height is:';
                $answer = '20 m';
                $explanation = 'tan 45° = 1, so height = base = 20 m.';
            } else {
                $question = 'The maximum value of sin θ is:';
                $answer = '1';
                $explanation = 'The range of sin θ is from -1 to 1.';
            }

            $rows[] = $this->makeLocalizedRow($category, 'english', $question, '', $this->normalizeOptions([$answer, '0', '√3/2', '2'], $answer), $explanation, '', $this->difficultyByIndex($i), $i + 1);
        }

        return $rows;
    }

    protected function buildMathGeometryRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Triangle', 'sum of angles is 180°'],
            ['Circle', 'diameter is twice the radius'],
        ], 'english');
    }

    protected function buildMathCoordinateRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Midpoint formula', '((x1 + x2)/2, (y1 + y2)/2)'],
            ['Distance formula', '√((x2-x1)^2 + (y2-y1)^2)'],
        ], 'english');
    }

    protected function buildMathMensuration2dRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Area of rectangle', 'length × breadth'],
            ['Circumference of circle', '2πr'],
        ], 'english');
    }

    protected function buildMathMensuration3dRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Volume of cube', 'a³'],
            ['CSA of cylinder', '2πrh'],
        ], 'english');
    }

    protected function buildMathPercentageRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $base = 200 + $i * 20;
            $percent = 10 + $i;
            $answer = (string) (($base * $percent) / 100);
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                "What is {$percent}% of {$base}?",
                '',
                $this->normalizeOptions([$answer, (string) ((int) $answer + 10), (string) max(1, (int) $answer - 10), (string) ((int) $answer + 20)], $answer),
                'Use Percentage = (value/100) × total.',
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }

        return $rows;
    }

    protected function buildMathProfitLossRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $cp = 100 + $i * 20;
            $sp = $cp + 20;
            $answer = '20%';
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                "A shopkeeper buys an article for ₹{$cp} and sells it for ₹{$sp}. His profit percent is:",
                '',
                $this->normalizeOptions([$answer, '10%', '15%', '25%'], $answer),
                'Profit % = (Profit / CP) × 100.',
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }
        return $rows;
    }

    protected function buildMathDiscountRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $mp = 500 + $i * 50;
            $discount = 10;
            $sp = $mp * 0.9;
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                "An article marked at ₹{$mp} is sold at {$discount}% discount. The selling price is:",
                '',
                $this->normalizeOptions([(string) $sp, (string) ($sp + 20), (string) ($sp - 20), (string) ($mp - 10)], (string) $sp),
                'Selling price = Marked price × (100 - discount)% / 100.',
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }
        return $rows;
    }

    protected function buildMathSimpleInterestRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $p = 1000 + $i * 500;
            $r = 5;
            $t = 2;
            $si = ($p * $r * $t) / 100;
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                "Find the simple interest on ₹{$p} at {$r}% per annum for {$t} years.",
                '',
                $this->normalizeOptions([(string) $si, (string) ($si + 50), (string) max(1, $si - 50), (string) ($si + 100)], (string) $si),
                'SI = PRT / 100.',
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }
        return $rows;
    }

    protected function buildMathCompoundInterestRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $p = 1000;
            $r = 10;
            $t = 2;
            $amount = $p * (1 + $r / 100) ** $t;
            $ci = $amount - $p;
            $question = Str::contains($category->slug, 'two-amounts')
                ? "The amount on ₹{$p} compounded annually at {$r}% for {$t} years is:"
                : "The compound interest on ₹{$p} at {$r}% for {$t} years is:";
            $answer = Str::contains($category->slug, 'two-amounts') ? (string) $amount : (string) $ci;
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                $question,
                '',
                $this->normalizeOptions([$answer, (string) ($ci + 20), (string) ($ci + 40), (string) ($amount + 20)], $answer),
                'Use A = P(1 + r/100)^t, then CI = A - P.',
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }
        return $rows;
    }

    protected function buildMathRatioRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Ratio 2:3', 'for every 2 parts there are 3 parts'],
            ['Direct proportion', 'both quantities increase or decrease together'],
        ], 'english');
    }

    protected function buildMathMixtureRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Alligation', 'used to find the mixing ratio'],
            ['Repeated dilution', 'removal and replacement method'],
        ], 'english');
    }

    protected function buildMathPartnershipRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Simple partnership', 'profit shared in the ratio of investment'],
            ['Compound partnership', 'time of investment also matters'],
        ], 'english');
    }

    protected function buildMathAverageRows(TaxonomyCategoryTopic $category): array
    {
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $numbers = [10 + $i, 20 + $i, 30 + $i];
            $average = array_sum($numbers) / count($numbers);
            $rows[] = $this->makeLocalizedRow(
                $category,
                'english',
                'Find the average of '.implode(', ', $numbers).'.',
                '',
                $this->normalizeOptions([(string) $average, (string) ($average + 2), (string) ($average - 2), (string) ($average + 4)], (string) $average),
                'Average = sum of observations / number of observations.',
                '',
                $this->difficultyByIndex($i),
                $i + 1
            );
        }
        return $rows;
    }

    protected function buildMathTimeWorkRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['A can do a work in 10 days', 'A’s one-day work is 1/10'],
            ['Work and wages', 'wages are shared in the ratio of work done'],
        ], 'english');
    }

    protected function buildMathPipeRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Pipe A fills a tank in 6 hours', 'its one-hour work is 1/6'],
            ['Leakage', 'it reduces the net filling rate'],
        ], 'english');
    }

    protected function buildMathDistanceRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Distance', 'speed × time'],
            ['Average speed', 'total distance / total time'],
        ], 'english');
    }

    protected function buildMathBoatRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Downstream speed', 'speed of boat + speed of stream'],
            ['Upstream speed', 'speed of boat - speed of stream'],
        ], 'english');
    }

    protected function buildMathRaceRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Head start', 'advantage given before the race begins'],
            ['Beating by distance', 'when one runner finishes and the other is behind'],
        ], 'english');
    }

    protected function buildMathPermutationRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Permutation', 'arrangement of objects where order matters'],
            ['Combination', 'selection of objects where order does not matter'],
        ], 'english');
    }

    protected function buildMathProbabilityRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Probability', 'favourable outcomes / total outcomes'],
            ['Compound event', 'combined probability across multiple trials'],
        ], 'english');
    }

    protected function buildMathStatisticsRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Mean', 'sum of observations divided by number of observations'],
            ['Median', 'middle value of the ordered data'],
        ], 'english');
    }

    protected function buildReasoningAnalogyRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Doctor : Hospital', 'Teacher : School'],
            ['Book : Read', 'Food : Eat'],
        ], 'english');
    }

    protected function buildReasoningBloodRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Father’s son', 'brother'],
            ['Mother’s daughter', 'sister'],
        ], 'english');
    }

    protected function buildReasoningDirectionRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['East then right turn', 'South'],
            ['North then left turn', 'West'],
        ], 'english');
    }

    protected function buildReasoningCodingRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['CAT -> DBU', 'each letter shifted by one'],
            ['DOG -> EPH', 'successive letters advanced by one'],
        ], 'english');
    }

    protected function buildReasoningClassificationRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Apple', 'fruit'],
            ['Carrot', 'vegetable'],
        ], 'english');
    }

    protected function buildReasoningSeriesRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['2, 4, 6, 8', 'even number series'],
            ['A, C, E, G', 'alphabet skipping one letter'],
        ], 'english');
    }

    protected function buildReasoningSyllogismRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['All roses are flowers; all flowers are plants', 'all roses are plants'],
            ['Some cats are black; all black things are useful', 'some cats may be useful'],
        ], 'english');
    }

    protected function buildReasoningArrangementRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Five persons sit in a row', 'relative left-right positioning matters'],
            ['Circular arrangement', 'clockwise and anticlockwise positions matter'],
        ], 'english');
    }

    protected function buildReasoningPuzzleRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Floor puzzle', 'based on vertical positions'],
            ['Box puzzle', 'based on fixed order or colour constraints'],
        ], 'english');
    }

    protected function buildReasoningClockRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['At 3 o’clock', 'hands are at right angle'],
            ['Leap year', 'has 366 days'],
        ], 'english');
    }

    protected function buildReasoningMirrorRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Mirror image', 'left and right are interchanged'],
            ['Water image', 'top and bottom are interchanged'],
        ], 'english');
    }

    protected function buildReasoningFigureRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Triangle count', 'count all small and large triangles'],
            ['Square count', 'count overlapping squares carefully'],
        ], 'english');
    }

    protected function buildReasoningNonVerbalSeriesRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Increasing sides', 'figure complexity rises step by step'],
            ['Rotating arrow', 'orientation changes in a fixed pattern'],
        ], 'english');
    }

    protected function buildReasoningRankingRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['5th from top and 8th from bottom', 'total is 12'],
            ['Rank from left and right', 'sum ranks minus one gives total'],
        ], 'english');
    }

    protected function buildReasoningStatementRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Statement and assumption', 'assumption is unstated but taken for granted'],
            ['Statement and conclusion', 'conclusion follows logically from the statement'],
        ], 'english');
    }

    protected function buildReasoningMissingRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['A, C, ?, G', 'E'],
            ['2, 4, ?, 8', '6'],
        ], 'english');
    }

    protected function buildReasoningArithmeticRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['6 workers finish a job in 10 days', 'work relation can be used'],
            ['Age problem', 'difference in ages remains constant'],
        ], 'english');
    }

    protected function buildReasoningDecisionRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Decision making', 'choose the most ethical and practical action'],
            ['Priority setting', 'select the action that solves the core problem first'],
        ], 'english');
    }

    protected function buildReasoningCubeRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Opposite faces of a die', 'sum to seven on a standard die'],
            ['Cube painting', 'corner cubes have three painted faces'],
        ], 'english');
    }

    protected function buildReasoningVennRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Venn diagram', 'shows overlapping sets'],
            ['Subset', 'one set lies fully inside another'],
        ], 'english');
    }

    protected function buildReasoningDataSufficiencyRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Statement I alone sufficient', 'answer can be obtained from statement I only'],
            ['Both statements needed', 'neither alone is sufficient'],
        ], 'english');
    }

    protected function buildReasoningCauseRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Heavy rain', 'flooding may occur'],
            ['Poor maintenance', 'machine breakdown may occur'],
        ], 'english');
    }

    protected function buildReasoningInputRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Input-output arrangement', 'items move step by step according to a rule'],
            ['Alphabetical processing', 'words are arranged in lexicographic order'],
        ], 'english');
    }

    protected function buildReasoningPaperRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Paper folding', 'holes appear symmetrically when unfolded'],
            ['Paper cutting', 'cut pattern repeats across fold lines'],
        ], 'english');
    }

    protected function buildReasoningEmbeddedRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Embedded figure', 'a smaller shape hidden inside a larger figure'],
            ['Tracing pattern', 'follow the line without lifting the eye'],
        ], 'english');
    }

    protected function buildReasoningNonVerbalAnalogyRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Shape rotation', 'second figure is a rotated form of the first'],
            ['Shading analogy', 'same shading change must be repeated'],
        ], 'english');
    }

    protected function buildReasoningNonVerbalClassificationRows(TaxonomyCategoryTopic $category): array
    {
        return $this->buildPairRows($category, [
            ['Odd figure', 'one figure breaks the common visual rule'],
            ['Pattern family', 'three figures share the same transformation'],
        ], 'english');
    }

    /**
     * @return array<int, array{0:string,1:string}>
     */
    protected function generalAwarenessPairs(string $slug): array
    {
        return match ($slug) {
            'gk-geography-solar-system' => [['Mars', 'the Red Planet'], ['Jupiter', 'the largest planet in the Solar System']],
            'gk-geography-longitude-latitude' => [['Latitude', 'measures angular distance north or south of the Equator'], ['Longitude', 'measures angular distance east or west of the Prime Meridian']],
            'gk-geography-earth-interior-plate-tectonics' => [['Mantle', 'layer below the crust'], ['Plate tectonics', 'movement of lithospheric plates']],
            'gk-geography-rocks-continents-oceans' => [['Igneous rock', 'formed by cooling of magma'], ['Pacific Ocean', 'largest ocean on Earth']],
            'gk-geography-geomorphology-landforms' => [['Delta', 'deposition landform at a river mouth'], ['V-shaped valley', 'formed by river erosion']],
            'gk-geography-atmosphere' => [['Troposphere', 'lowest layer where weather occurs'], ['Ozone layer', 'located mainly in the stratosphere']],
            'gk-geography-wind-ocean-current-cyclone' => [['Monsoon wind', 'seasonal reversal of winds'], ['Gulf Stream', 'warm ocean current in the Atlantic Ocean']],
            'gk-geography-india-location' => [['Tropic of Cancer', 'passes almost through the middle of India'], ['Indian Standard Time', 'based on 82.5° east longitude']],
            'gk-geography-himalayas' => [['Kanchenjunga', 'highest peak of India'], ['Himadri', 'the Greater Himalaya range']],
            'gk-geography-peninsular-plateaus' => [['Deccan Plateau', 'triangular plateau region of India'], ['Malwa Plateau', 'located in western Madhya Pradesh']],
            'gk-geography-northern-plain-islands' => [['Indo-Gangetic plain', 'formed by alluvial deposits'], ['Lakshadweep', 'coral island group in the Arabian Sea']],
            'gk-geography-himalayan-rivers' => [['Ganga', 'originates from the Gangotri glacier'], ['Brahmaputra', 'enters India through Arunachal Pradesh']],
            'gk-geography-peninsular-rivers' => [['Godavari', 'longest peninsular river'], ['Narmada', 'flows westward into the Arabian Sea']],
            'gk-geography-dams-lakes-waterfall' => [['Bhakra Nangal', 'built on the Sutlej River'], ['Jog Falls', 'located in Karnataka']],
            'gk-geography-monsoon' => [['Southwest monsoon', 'brings most of India’s rainfall'], ['Retreating monsoon', 'associated with rainfall in Tamil Nadu']],
            'gk-geography-forest-grassland' => [['Tropical evergreen forest', 'found in areas of heavy rainfall'], ['Savanna', 'grassland with scattered trees']],
            'gk-geography-soil-agriculture' => [['Alluvial soil', 'best suited for crops like wheat and rice'], ['Black soil', 'ideal for cotton cultivation']],
            'gk-geography-minerals' => [['Bauxite', 'ore of aluminium'], ['Mica', 'used in electrical industries']],
            'gk-geography-world-map' => [['Equator', '0° latitude'], ['Prime Meridian', '0° longitude']],
            'gk-geography-national-parks' => [['Jim Corbett National Park', 'located in Uttarakhand'], ['Kaziranga National Park', 'famous for one-horned rhinoceros']],
            'gk-geography-transport' => [['Golden Quadrilateral', 'major highway network project in India'], ['Konkan Railway', 'runs along India’s western coast']],

            'gk-ancient-history-stone-age' => [['Palaeolithic', 'Old Stone Age'], ['Neolithic', 'period associated with farming and polished tools']],
            'gk-ancient-history-indus-valley-civilization' => [['Lothal', 'known for its dockyard'], ['Kalibangan', 'known for ploughed field evidence']],
            'gk-ancient-history-vedic-age' => [['Rigveda', 'oldest Vedic text'], ['Sabha and Samiti', 'important assemblies in Vedic society']],
            'gk-ancient-history-jainism-buddhism' => [['Mahavira', '24th Tirthankara of Jainism'], ['Gautama Buddha', 'attained enlightenment at Bodh Gaya']],
            'gk-ancient-history-mahajanapadas' => [['Magadha', 'most powerful Mahajanapada later'], ['Vajji', 'famous republican Mahajanapada']],
            'gk-ancient-history-maurya-dynasty' => [['Chandragupta Maurya', 'founder of the Maurya Empire'], ['Ashoka', 'famous for the Kalinga war and edicts']],
            'gk-ancient-history-post-maurya-dynasties' => [['Kanishka', 'important ruler of the Kushana dynasty'], ['Satavahanas', 'important post-Mauryan dynasty of the Deccan']],
            'gk-ancient-history-gupta-dynasty' => [['Samudragupta', 'known as the Napoleon of India'], ['Chandragupta II', 'also known as Vikramaditya']],
            'gk-ancient-history-post-gupta-dynasties' => [['Harshavardhana', 'ruled from Kannauj'], ['Pulakeshin II', 'powerful Chalukya ruler']],
            'gk-ancient-history-sangam-age' => [['Madurai', 'important centre of the Sangam age'], ['Tolkappiyam', 'ancient Tamil grammatical work']],
            'gk-ancient-history-tripartite-struggle-cholas' => [['Tripartite struggle', 'conflict for Kannauj'], ['Rajaraja I', 'great Chola ruler']],

            'gk-medieval-history-delhi-sultanate' => [['Qutub-ud-din Aibak', 'founder of the Slave dynasty'], ['Alauddin Khalji', 'introduced market control measures']],
            'gk-medieval-history-vijayanagara-bahmani' => [['Krishnadevaraya', 'famous ruler of Vijayanagara'], ['Bahmani kingdom', 'established in the Deccan']],
            'gk-medieval-history-mughal-empire' => [['Babur', 'founded the Mughal Empire in India'], ['Akbar', 'introduced Sulh-i-kul']],
            'gk-medieval-history-marathas' => [['Shivaji', 'founder of the Maratha state'], ['Peshwa', 'prime minister who became powerful in the Maratha administration']],
            'gk-medieval-history-bhakti-sufi-movements' => [['Kabir', 'criticised religious orthodoxy'], ['Khwaja Moinuddin Chishti', 'famous Sufi saint of Ajmer']],

            'gk-modern-history-advent-of-europeans' => [['Vasco da Gama', 'reached Calicut in 1498'], ['Battle of Plassey', 'laid the foundation of British rule in India']],
            'gk-modern-history-socio-religious-reforms' => [['Raja Ram Mohan Roy', 'founded the Brahmo Samaj'], ['Swami Dayanand Saraswati', 'founded the Arya Samaj']],
            'gk-modern-history-revolt-of-1857' => [['Mangal Pandey', 'associated with the beginning of the revolt of 1857'], ['Rani Lakshmibai', 'led the revolt in Jhansi']],
            'gk-modern-history-indian-national-congress' => [['A. O. Hume', 'associated with the formation of the Indian National Congress'], ['1885', 'year of the first session of the INC']],
            'gk-modern-history-bengal-partition' => [['1905', 'year of the partition of Bengal'], ['Swadeshi Movement', 'started in protest against the partition of Bengal']],
            'gk-modern-history-gandhian-era' => [['Champaran', 'first satyagraha of Gandhi in India'], ['Dandi March', 'associated with the Salt Satyagraha']],
            'gk-modern-history-cdm-simon-commission' => [['Simon Commission', 'had no Indian member'], ['Civil Disobedience Movement', 'launched in 1930']],
            'gk-modern-history-quit-india-movement' => [['1942', 'year of the Quit India Movement'], ['Do or Die', 'famous call associated with Quit India']],
            'gk-modern-history-governor-general-viceroy' => [['Lord William Bentinck', 'abolished Sati'], ['Lord Mountbatten', 'last Viceroy of India']],

            'gk-polity-making-salient-features' => [['Constituent Assembly', 'framed the Constitution of India'], ['Parliamentary system', 'important feature of the Indian Constitution']],
            'gk-polity-preamble-parts-schedules' => [['Preamble', 'describes India as a sovereign socialist secular democratic republic'], ['Schedule', 'contains lists and tabular details of the Constitution']],
            'gk-polity-fundamental-rights-dpsp-duties' => [['Article 32', 'Right to constitutional remedies'], ['Fundamental Duties', 'added by the 42nd Constitutional Amendment']],
            'gk-polity-union-executive' => [['President', 'constitutional head of India'], ['Prime Minister', 'real executive head of the Union']],
            'gk-polity-parliament-state-legislature' => [['Lok Sabha', 'House of the People'], ['Rajya Sabha', 'Council of States']],
            'gk-polity-judiciary' => [['Supreme Court', 'highest judicial body of India'], ['High Court', 'highest court at the state level']],
            'gk-polity-emergency-amendments' => [['Article 352', 'National Emergency'], ['Article 368', 'procedure for constitutional amendment']],
            'gk-polity-centre-state-relations' => [['Union List', 'subjects on which only Parliament can legislate'], ['Governor', 'link between Centre and state']],
            'gk-polity-local-government' => [['73rd Amendment', 'related to Panchayati Raj institutions'], ['74th Amendment', 'related to municipalities']],
            'gk-polity-constitutional-non-constitutional-bodies-acts' => [['Election Commission', 'constitutional body for conducting elections'], ['NITI Aayog', 'non-constitutional policy think tank']],

            'gk-economics-basic-concepts' => [['GDP', 'value of final goods and services produced within a country'], ['Opportunity cost', 'next best alternative forgone']],
            'gk-economics-demand-supply' => [['Law of demand', 'quantity demanded falls when price rises'], ['Equilibrium price', 'price where demand equals supply']],
            'gk-economics-national-income' => [['NDP', 'GDP minus depreciation'], ['Per capita income', 'national income divided by population']],
            'gk-economics-inflation-unemployment' => [['Inflation', 'persistent rise in the general price level'], ['Seasonal unemployment', 'employment problem due to seasonal nature of work']],
            'gk-economics-money-banking' => [['RBI', 'central bank of India'], ['Repo rate', 'rate at which RBI lends to commercial banks']],
            'gk-economics-budget-taxation' => [['Fiscal deficit', 'excess of government expenditure over receipts excluding borrowings'], ['Direct tax', 'tax paid directly by the person on whom it is imposed']],
            'gk-economics-bop-foreign-trade' => [['Balance of payments', 'systematic record of a country’s economic transactions with the world'], ['WTO', 'global body dealing with trade rules']],
            'gk-economics-planning-reforms' => [['NITI Aayog', 'replaced the Planning Commission'], ['Liberalisation', 'reduction of government controls in the economy']],
            'gk-economics-poverty-schemes' => [['MGNREGA', 'guarantees rural wage employment'], ['Poverty line', 'minimum income threshold used to identify poverty']],

            'gk-static-gk-dance-forms' => [['Bharatanatyam', 'classical dance form of Tamil Nadu'], ['Kathak', 'classical dance form associated with North India']],
            'gk-static-gk-music-instruments-gharanas' => [['Sitar', 'string instrument'], ['Gwalior Gharana', 'important gharana of Hindustani music']],
            'gk-static-gk-important-days' => [['26 January', 'Republic Day of India'], ['5 June', 'World Environment Day']],
            'gk-static-gk-books-authors' => [['Discovery of India', 'written by Jawaharlal Nehru'], ['Wings of Fire', 'autobiography associated with A. P. J. Abdul Kalam']],
            'gk-static-gk-sports' => [['Hockey', 'national game is commonly associated with it in GK context'], ['Thomas Cup', 'international men’s badminton team championship']],
            'gk-static-gk-awards-honours' => [['Bharat Ratna', 'highest civilian award of India'], ['Oscar Awards', 'internationally associated with cinema']],
            'gk-static-gk-organisations' => [['United Nations', 'headquarters in New York'], ['WHO', 'specialised UN agency for global health']],
            'gk-static-gk-government-schemes' => [['PM Jan Dhan Yojana', 'financial inclusion scheme'], ['Ayushman Bharat', 'health insurance scheme']],
            'gk-static-gk-festivals' => [['Baisakhi', 'harvest festival of Punjab'], ['Onam', 'important festival of Kerala']],
            'gk-static-gk-census' => [['Census of India', 'conducted every ten years'], ['Sex ratio', 'number of females per 1000 males']],
            default => throw new RuntimeException('Unhandled General Awareness category: '.$slug),
        };
    }

    /**
     * @return array<int, array{0:string,1:string}>
     */
    protected function sciencePairs(string $slug): array
    {
        return match ($slug) {
            'physics-motion' => [['Velocity', 'rate of change of displacement'], ['Acceleration', 'rate of change of velocity']],
            'physics-force-laws-motion' => [['Newton’s first law', 'law of inertia'], ['Momentum', 'product of mass and velocity']],
            'physics-gravitation-work' => [['Gravitational force', 'force of attraction between masses'], ['Work', 'force multiplied by displacement']],
            'physics-sound' => [['Sound', 'travels fastest in solids'], ['Frequency', 'determines the pitch of sound']],
            'physics-reflection-refraction' => [['Reflection', 'bouncing back of light'], ['Refraction', 'bending of light when it changes medium']],
            'physics-human-eye-vision' => [['Retina', 'screen of the eye where image is formed'], ['Myopia', 'defect of seeing nearby objects clearly']],
            'physics-electricity' => [['Current', 'flow of electric charge'], ['Ohm’s law', 'V = IR']],
            'physics-magnetic-effect-current' => [['Electromagnet', 'temporary magnet made by current'], ['Magnetic field', 'region around a magnet where force is experienced']],

            'chem-matter' => [['Matter', 'anything that has mass and occupies space'], ['Evaporation', 'conversion of liquid into vapour']],
            'chem-atom-structure' => [['Electron', 'negatively charged particle'], ['Nucleus', 'central part of the atom']],
            'chem-periodic-table' => [['Mendeleev', 'father of the periodic table'], ['Periods', 'horizontal rows in the periodic table']],
            'chem-chemical-reactions' => [['Oxidation', 'addition of oxygen or removal of hydrogen'], ['Reduction', 'removal of oxygen or addition of hydrogen']],
            'chem-metals-non-metals' => [['Copper', 'good conductor of electricity'], ['Sulphur', 'non-metal']],
            'chem-acid-base-salt' => [['Litmus', 'indicator used to test acids and bases'], ['Sodium chloride', 'common salt']],
            'chem-carbon-compounds' => [['Methane', 'simplest hydrocarbon'], ['Ethanol', 'alcohol used in sanitisers and fuel blends']],

            'biology-cell' => [['Mitochondria', 'powerhouse of the cell'], ['Nucleus', 'controls cellular activities']],
            'biology-plant-animal-tissue' => [['Xylem', 'conducts water in plants'], ['Muscle tissue', 'helps in body movement']],
            'biology-plant-animal-kingdom' => [['Mammals', 'animals that feed their young with milk'], ['Bryophytes', 'amphibians of the plant kingdom']],
            'biology-nervous-system' => [['Neuron', 'structural and functional unit of the nervous system'], ['Brain', 'chief coordinating organ of the body']],
            'biology-hormones-plant-movements' => [['Auxin', 'plant hormone involved in growth'], ['Insulin', 'hormone that regulates blood sugar']],
            'biology-reproduction' => [['Fertilisation', 'fusion of male and female gametes'], ['Budding', 'asexual reproduction seen in yeast']],
            'biology-digestion-respiration' => [['Stomach', 'begins protein digestion with gastric juice'], ['Alveoli', 'site of gaseous exchange in lungs']],
            'biology-circulatory-excretory-system' => [['Heart', 'pumps blood through the body'], ['Kidney', 'filters nitrogenous wastes from blood']],
            'biology-diseases' => [['Malaria', 'spread by female Anopheles mosquito'], ['Tuberculosis', 'caused by a bacterium']],
            'biology-nutrients' => [['Vitamin C', 'helps prevent scurvy'], ['Protein', 'body-building nutrient']],
            'biology-heredity-evolution' => [['Gregor Mendel', 'father of genetics'], ['Natural selection', 'key idea in evolution']],

            'environment-basics' => [['Environment', 'sum total of surrounding conditions'], ['Pollution', 'undesirable change in the environment']],
            'environment-ecosystem' => [['Ecosystem', 'interaction of living organisms with their environment'], ['Producer', 'organism that makes its own food']],
            'environment-trophic-dynamics-energy-transfer' => [['Food chain', 'shows transfer of energy from one organism to another'], ['10% law', 'only a small fraction of energy is passed to the next trophic level']],
            'environment-biogeochemical-cycles' => [['Carbon cycle', 'movement of carbon through atmosphere and organisms'], ['Nitrogen cycle', 'conversion of nitrogen into usable forms']],
            'environment-conventions' => [['Montreal Protocol', 'related to ozone layer protection'], ['Kyoto Protocol', 'related to greenhouse gas emission reduction']],
            default => throw new RuntimeException('Unhandled General Science category: '.$slug),
        };
    }

    /**
     * @return array<int, array{0:string,1:string}>
     */
    protected function haryanaPairs(string $slug): array
    {
        return match ($slug) {
            'gk-haryana-intro-symbols' => [['चंडीगढ़', 'हरियाणा और पंजाब की संयुक्त राजधानी'], ['हरियाणा', '1966 में अलग राज्य बना']],
            'gk-haryana-intro-map' => [['उत्तर', 'हरियाणा की सीमा हिमाचल प्रदेश से लगती है'], ['यमुना', 'हरियाणा की पूर्वी सीमा के निकट बहती है']],
            'gk-haryana-intro-census' => [['2011 जनगणना', 'हरियाणा की साक्षरता दर लगभग 76.64% रही'], ['लिंगानुपात', 'प्रति 1000 पुरुषों पर महिलाओं की संख्या']],
            'gk-haryana-polity-intro-constitution' => [['1966', 'हरियाणा राज्य गठन का वर्ष'], ['एक सदनीय विधानसभा', 'हरियाणा में यही विधानमंडलीय व्यवस्था है']],
            'gk-haryana-polity-governor-cm-cabinet' => [['मुख्यमंत्री', 'राज्य सरकार का वास्तविक प्रमुख'], ['राज्यपाल', 'राज्य का संवैधानिक प्रमुख']],
            'gk-haryana-polity-legislature-judiciary' => [['हरियाणा विधानसभा', 'राज्य का विधायी सदन'], ['पंजाब एवं हरियाणा उच्च न्यायालय', 'चंडीगढ़ में स्थित']],
            'gk-haryana-polity-local' => [['पंचायती राज', 'ग्रामीण स्थानीय शासन प्रणाली'], ['नगरपालिका', 'शहरी स्थानीय निकाय']],
            'gk-haryana-geo-physical-climate-rivers' => [['अरावली', 'हरियाणा के दक्षिण भाग की प्रमुख पर्वतमाला'], ['घग्घर', 'हरियाणा की महत्त्वपूर्ण मौसमी नदी']],
            'gk-haryana-geo-resources-wildlife' => [['सुल्तानपुर राष्ट्रीय उद्यान', 'हरियाणा का प्रसिद्ध पक्षी विहार'], ['खनिज', 'हरियाणा में चूना-पत्थर और पत्थर का उत्पादन']],
            'gk-haryana-economy-agri-irrigation-animal' => [['गेहूँ', 'हरियाणा की प्रमुख रबी फसल'], ['मुर्रा भैंस', 'हरियाणा की प्रसिद्ध पशु नस्ल']],
            'gk-haryana-economy-energy-transport' => [['पानीपत रिफाइनरी', 'हरियाणा की महत्त्वपूर्ण औद्योगिक इकाई'], ['राष्ट्रीय राजमार्ग', 'हरियाणा के परिवहन तंत्र का प्रमुख भाग']],
            'gk-haryana-economy-education-health' => [['रोहतक', 'उच्च शिक्षा और चिकित्सा संस्थानों के लिए प्रसिद्ध'], ['स्वास्थ्य संकेतक', 'मातृ और शिशु स्वास्थ्य से जुड़े आँकड़े']],
            'gk-haryana-economy-budget' => [['राजकोषीय नीति', 'राज्य के आय-व्यय प्रबंधन से संबंधित'], ['बजट', 'सरकार की वार्षिक वित्तीय रूपरेखा']],
            'gk-haryana-history-naming-sources' => [['कुरुक्षेत्र', 'हरियाणा के इतिहास का प्रमुख सांस्कृतिक क्षेत्र'], ['पुरातत्व', 'प्राचीन सभ्यताओं के अध्ययन का स्रोत']],
            'gk-haryana-history-prehistoric-indus' => [['राखीगढ़ी', 'सिंधु सभ्यता का महत्त्वपूर्ण स्थल'], ['बनावली', 'हरियाणा का हड़प्पाकालीन स्थल']],
            'gk-haryana-history-vedic' => [['ऋग्वैदिक संस्कृति', 'सरस्वती क्षेत्र से जुड़ी मानी जाती है'], ['यज्ञ', 'वैदिक जीवन का प्रमुख अंग']],
            'gk-haryana-history-ganarajya-dynasties' => [['यौधेय', 'हरियाणा क्षेत्र का प्राचीन गणराज्य'], ['पुष्यमित्र', 'प्रारंभिक राजवंशीय परंपराओं से जुड़ा नाम']],
            'gk-haryana-history-medieval' => [['तराइन', 'मध्यकालीन युद्धों के लिए प्रसिद्ध क्षेत्र'], ['पानीपत', 'ऐतिहासिक युद्धभूमि']],
            'gk-haryana-history-religious-ancient' => [['बौद्ध धर्म', 'अहिंसा और मध्यम मार्ग पर बल'], ['जैन धर्म', 'तीर्थंकर परंपरा से जुड़ा धर्म']],
            'gk-haryana-history-religious-modern' => [['आर्य समाज', 'आधुनिक सामाजिक-धार्मिक सुधार आंदोलन'], ['भक्ति आंदोलन', 'भक्ति और समानता पर जोर']],
            'gk-haryana-history-british-freedom' => [['1857', 'विद्रोह का महत्त्वपूर्ण वर्ष'], ['स्वतंत्रता संग्राम', 'ब्रिटिश शासन के विरुद्ध राष्ट्रीय आंदोलन']],
            'gk-haryana-static-costume' => [['घाघरा', 'हरियाणा की पारंपरिक महिलाओं की वेशभूषा का भाग'], ['पगड़ी', 'पारंपरिक पुरुष परिधान से जुड़ी वस्तु']],
            'gk-haryana-static-art-architecture' => [['मूर्तिकला', 'प्रतिमाओं और आकृतियों की कला'], ['स्थापत्य', 'निर्माण कला से संबंधित']],
            'gk-haryana-static-forts-tourism' => [['पिंजौर गार्डन', 'हरियाणा का प्रसिद्ध पर्यटन स्थल'], ['स्मारक', 'ऐतिहासिक विरासत के प्रतीक']],
            'gk-haryana-static-fairs-festivals' => [['सूरजकुंड मेला', 'हरियाणा का प्रसिद्ध शिल्प मेला'], ['तीज', 'हरियाणा का महत्त्वपूर्ण उत्सव']],
            'gk-haryana-static-folk-music-dance' => [['फाग', 'हरियाणा का लोकगीत रूप'], ['धमाल', 'हरियाणा का लोकनृत्य']],
            'gk-haryana-static-religious-places' => [['कुरुक्षेत्र', 'धार्मिक और ऐतिहासिक दृष्टि से महत्त्वपूर्ण'], ['अग्रोहा', 'धार्मिक-ऐतिहासिक स्थल']],
            'gk-haryana-static-folk-beliefs' => [['लोक आस्था', 'जनमानस की पारंपरिक मान्यताएँ'], ['विश्वास', 'सांस्कृतिक परंपराओं से जुड़ी धारणाएँ']],
            'gk-haryana-static-language-dialects' => [['हरियाणवी', 'हरियाणा की प्रमुख बोली'], ['अहीरवाटी', 'दक्षिणी हरियाणा में बोली जाने वाली बोली']],
            'gk-haryana-static-literature' => [['पंडित लख्मीचंद', 'हरियाणा के लोक साहित्य से जुड़े प्रसिद्ध नाम'], ['सांग', 'हरियाणा की पारंपरिक लोकनाट्य शैली']],
            'gk-haryana-static-customs-caste' => [['रीति-रिवाज', 'सामाजिक परंपराएँ'], ['जातिगत व्यवस्था', 'पारंपरिक सामाजिक संरचना']],
            'gk-haryana-static-sports' => [['कुश्ती', 'हरियाणा का लोकप्रिय खेल'], ['नीरज चोपड़ा', 'हरियाणा से जुड़े प्रसिद्ध खिलाड़ी']],
            'gk-haryana-static-schemes' => [['बेटी बचाओ बेटी पढ़ाओ', 'लड़कियों के कल्याण से जुड़ी योजना'], ['किसान कल्याण', 'कृषि हित से जुड़े कार्यक्रम']],
            'gk-haryana-static-current' => [['जी-20', 'भारत की वैश्विक मेजबानी से जुड़ा समसामयिक विषय'], ['खेल उपलब्धि', 'हरियाणा के खिलाड़ियों की समसामयिक सफलता']],
            'gk-haryana-static-awards-honours' => [['हरियाणा गौरव', 'राज्य स्तरीय सम्मान का सामान्य संदर्भ'], ['सम्मान', 'उल्लेखनीय योगदान के लिए दिया जाने वाला पुरस्कार']],
            default => throw new RuntimeException('Unhandled Haryana GK category: '.$slug),
        };
    }

    protected function difficultyByIndex(int $index): string
    {
        return $index < 4 ? 'easy' : ($index < 8 ? 'medium' : 'hard');
    }

    protected function hcf(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return abs($a);
    }

    protected function lcm(int $a, int $b): int
    {
        return (int) abs(($a * $b) / max(1, $this->hcf($a, $b)));
    }

    protected function fractionToString(int $num, int $den): string
    {
        $g = $this->hcf($num, $den);

        return intdiv($num, $g).'/'.intdiv($den, $g);
    }

    protected function unitDigit(int $base, int $power): int
    {
        $result = 1;
        for ($i = 0; $i < $power; $i++) {
            $result = ($result * $base) % 10;
        }

        return $result;
    }

    protected function trailingZeros(int $n): int
    {
        $count = 0;
        while ($n > 0) {
            $n = intdiv($n, 5);
            $count += $n;
        }

        return $count;
    }

    protected function countFactors(int $n): int
    {
        $count = 0;
        for ($i = 1; $i * $i <= $n; $i++) {
            if ($n % $i === 0) {
                $count += ($i * $i === $n) ? 1 : 2;
            }
        }

        return $count;
    }
}
