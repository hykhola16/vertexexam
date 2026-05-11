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

        $this->assertSame('Readable fallback answer.', $result['message']);
        $this->assertTrue($result['needs_review']);
    }
}
