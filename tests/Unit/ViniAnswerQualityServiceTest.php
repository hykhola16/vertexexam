<?php

namespace Tests\Unit;

use App\Services\Vini\ViniAnswerQualityService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ViniAnswerQualityServiceTest extends TestCase
{
    #[DataProvider('weakPromptProvider')]
    public function test_quality_service_flags_short_or_incomplete_answers(string $query, string $expectedSubject): void
    {
        $service = app(ViniAnswerQualityService::class);
        $result = $service->assess($query, 'Short answer');

        $this->assertTrue($result['is_weak']);
        $this->assertSame($expectedSubject, $result['subject']);
    }

    public static function weakPromptProvider(): array
    {
        return [
            ['ratio kya hota hai', 'math'],
            ['LCM ka shortcut batao', 'math'],
            ['average formula', 'math'],
            ['mensuration kya hota hai', 'math'],
            ['sandhi kya hoti hai', 'grammar'],
            ['parts of speech kya hai', 'grammar'],
        ];
    }
}
