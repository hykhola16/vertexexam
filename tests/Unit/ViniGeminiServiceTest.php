<?php

namespace Tests\Unit;

use App\Services\Vini\ViniGeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ViniGeminiServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'vini.gemini.api_key' => 'test-gemini-key',
            'vini.gemini.model' => 'gemini-2.5-flash',
            'vini.gemini.endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
        ]);
    }

    public function test_it_parses_fenced_json_answer_into_plain_message(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => <<<'TEXT'
```json
{"type":"final","message":"Simple answer from Vini.","confidence":"high","needs_review":false,"sources":[]}
```
TEXT,
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $result = app(ViniGeminiService::class)->ask('Explain ratio.');

        $this->assertSame('final', $result['type']);
        $this->assertSame('Simple answer from Vini.', $result['message']);
        $this->assertSame('high', $result['confidence']);
    }

    public function test_it_parses_double_encoded_json_message_payload(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => "\"{\\\"type\\\":\\\"final\\\",\\\"message\\\":\\\"Double encoded answer.\\\",\\\"confidence\\\":\\\"medium\\\",\\\"needs_review\\\":false,\\\"sources\\\":[]}\"",
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $result = app(ViniGeminiService::class)->ask('Explain average.');

        $this->assertSame('final', $result['type']);
        $this->assertSame('Double encoded answer.', $result['message']);
        $this->assertSame('medium', $result['confidence']);
    }

    public function test_it_extracts_message_from_json_like_text_when_full_parse_fails(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => '{"type":"final","message":"Readable fallback answer.","confidence":"high",}',
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $result = app(ViniGeminiService::class)->ask('Explain polity.');

        $this->assertStringNotContainsString('{"type"', $result['message']);
        $this->assertNotEmpty($result['message']);
        $this->assertTrue($result['needs_review']);
    }

    public function test_it_extracts_message_from_truncated_json_payload_instead_of_returning_raw_json(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => '{"type":"final","message":"Dekho bachcho, noun aur pronoun dono important hain. Noun naam batata hai aur pronoun noun ki jagah use hota hai',
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $result = app(ViniGeminiService::class)->ask('Explain noun and pronoun.');

        $this->assertContains($result['type'], ['final', 'clarification']);
        $this->assertStringNotContainsString('{"type"', $result['message']);
        $this->assertNotEmpty($result['message']);
        $this->assertTrue($result['needs_review']);
    }

    public function test_it_returns_user_safe_retry_message_when_truncated_structured_output_has_no_message_body(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => "```json\n{\n  \"type\": \"",
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $result = app(ViniGeminiService::class)->ask('Explain LCM and HCF.', ['grounding' => true]);

        $this->assertSame('final', $result['type']);
        $this->assertStringContainsString('dobara bhejiye', $result['message']);
        $this->assertStringNotContainsString('```json', $result['message']);
        $this->assertTrue($result['needs_review']);
    }

    public function test_it_retries_once_with_a_shorter_prompt_when_structured_output_is_truncated(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => '{"type":"final","message":"Incomplete',
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => 'Average chapter me average = total/number hota hai. Shortcut: equal difference cases me midpoint dekho. Example: 10, 20, 30 ka average 20 hota hai.',
                            ]],
                        ],
                    ]],
                ], 200),
        ]);

        $result = app(ViniGeminiService::class)->ask('Explain average.');

        $this->assertStringContainsString('average = total/number', $result['message']);
        $this->assertStringNotContainsString('Incomplete', $result['message']);
        Http::assertSentCount(2);
    }
}
