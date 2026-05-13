<?php

namespace Tests\Unit;

use App\Services\Vini\ViniClassifierService;
use Tests\TestCase;

class ViniClassifierServiceTest extends TestCase
{
    public function test_lcm_question_is_not_misclassified_as_current_affairs(): void
    {
        $result = app(ViniClassifierService::class)->classify('LCM aur HCF me difference ek example ke saath batao.');

        $this->assertSame('EXAM_SUBJECT', $result['intent']);
        $this->assertFalse($result['needs_grounding']);
    }

    public function test_mensuration_question_is_not_misclassified_as_app_feature_due_to_plan_substring(): void
    {
        $result = app(ViniClassifierService::class)->classify('Give me a complete but concise explanation of mensuration for beginner students.');

        $this->assertSame('EXAM_SUBJECT', $result['intent']);
    }

    public function test_basic_exam_topic_question_is_not_marked_off_topic(): void
    {
        $result = app(ViniClassifierService::class)->classify('Ratio and proportion ka basic concept simple Hinglish me samjhao.');

        $this->assertSame('EXAM_SUBJECT', $result['intent']);
    }

    public function test_haryana_typo_variant_is_normalized_for_static_gk_query(): void
    {
        $result = app(ViniClassifierService::class)->classify('hryna kb bna');

        $this->assertSame('EXAM_SUBJECT', $result['intent']);
        $this->assertFalse($result['needs_grounding']);
    }

    public function test_hindi_query_is_recognized_as_exam_subject(): void
    {
        $result = app(ViniClassifierService::class)->classify('संधि क्या होती है');

        $this->assertSame('EXAM_SUBJECT', $result['intent']);
    }
    public function test_ai_identity_query_is_classified_before_exam_subject(): void
    {
        $result = app(ViniClassifierService::class)->classify('tum kon ho');

        $this->assertSame('AI_IDENTITY', $result['intent']);
        $this->assertFalse($result['needs_grounding']);
    }

    public function test_platform_owner_query_is_classified_as_ai_identity(): void
    {
        $result = app(ViniClassifierService::class)->classify('vertex exam ka owner kon hai');

        $this->assertSame('AI_IDENTITY', $result['intent']);
    }
}
