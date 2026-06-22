<?php

namespace Tests\Unit;

use App\Support\Jobs\RecruitmentLifecycleOptions;
use PHPUnit\Framework\TestCase;

class RecruitmentLifecycleOptionsTest extends TestCase
{
    public function test_answer_key_dedupe_key_normalizes_case_spacing_and_nulls(): void
    {
        $first = RecruitmentLifecycleOptions::answerKeyDedupeKey([
            'exam_date' => '2026-06-14',
            'shift_name' => ' Shift 1 ',
            'paper_name' => 'HSSC CET 2026',
            'set_series' => null,
            'language' => ' ENGLISH ',
        ]);

        $second = RecruitmentLifecycleOptions::answerKeyDedupeKey([
            'exam_date' => '2026-06-14',
            'shift_name' => 'shift 1',
            'paper_name' => 'hssc   cet 2026',
            'set_series' => '',
            'language' => 'english',
        ]);

        $this->assertSame($first, $second);
        $this->assertSame(64, strlen($first));
    }
}
