<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Vini\MemoryService;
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
            'vini.memory.store' => 'array',
            'vini.memory.max_messages' => 3,
        ]);
    }

    public function test_it_keeps_only_last_three_normalized_messages(): void
    {
        $user = User::factory()->create();
        $service = app(MemoryService::class);
        $memory = $service->load($user);

        $messages = [
            ['raw' => 'Explain ratio', 'normalized' => 'explain ratio', 'tokens' => ['explain', 'ratio']],
            ['raw' => 'Explain proportion', 'normalized' => 'explain proportion', 'tokens' => ['explain', 'proportion']],
            ['raw' => 'Explain percentage', 'normalized' => 'explain percentage', 'tokens' => ['explain', 'percentage']],
            ['raw' => 'Explain profit loss', 'normalized' => 'explain profit loss', 'tokens' => ['explain', 'profit', 'loss']],
        ];

        foreach ($messages as $normalized) {
            $memory = $service->remember($user, $memory, $normalized, 'exam_related', [
                'source' => 'kb',
                'reason_code' => 'knowledge_base_hit',
                'meta' => ['title' => 'Math Topic'],
            ], []);
        }

        $stored = $service->load($user);

        $this->assertSame([
            'explain proportion',
            'explain percentage',
            'explain profit loss',
        ], $stored['messages']);
    }
}
