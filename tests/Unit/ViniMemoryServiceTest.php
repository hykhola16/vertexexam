<?php

namespace Tests\Unit;

use App\Services\Vini\ViniMemoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViniMemoryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',
            'vini.memory.ttl' => 3600,
            'vini.memory.max_tokens' => 30,
        ]);
    }

    public function test_it_trims_old_turns_to_stay_within_token_limit(): void
    {
        $service = app(ViniMemoryService::class);
        $sessionId = 'trim-history-session';

        $service->addTurn($sessionId, 'first short message', 'first short reply');
        $service->addTurn($sessionId, 'second short message', 'second short reply');
        $service->addTurn($sessionId, str_repeat('thirdword ', 18), 'third reply');

        $history = $service->getHistory($sessionId);

        $this->assertIsArray($history);
        $this->assertCount(1, $history);
        $this->assertStringContainsString('thirdword', $history[0]['user']);
    }

    public function test_it_truncates_a_single_oversized_turn(): void
    {
        $service = app(ViniMemoryService::class);
        $sessionId = 'truncate-single-turn-session';
        $longText = trim(str_repeat('explainthis ', 520));

        $service->addTurn($sessionId, $longText, $longText, ['intent' => 'EXAM_SUBJECT']);

        $history = $service->getHistory($sessionId);

        $this->assertIsArray($history);
        $this->assertCount(1, $history);
        $this->assertStringEndsWith('...[truncated]', $history[0]['user']);
        $this->assertStringEndsWith('...[truncated]', $history[0]['assistant']);
    }

    public function test_it_resolves_follow_up_pronoun_using_previous_subject_context(): void
    {
        $service = app(ViniMemoryService::class);
        $sessionId = 'follow-up-memory-session';

        $service->addTurn($sessionId, 'mera weak subject maths hai', 'Math par zyada focus kariye.');

        $resolved = $service->resolveFollowUpContext($sessionId, 'usko improve kaise karu');

        $this->assertSame('maths improve kaise karu', $resolved['resolved_message']);
        $this->assertStringContainsString('weak subject maths', (string) $resolved['memory_context']);
    }
}
