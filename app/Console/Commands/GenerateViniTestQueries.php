<?php

namespace App\Console\Commands;

use App\Models\ViniTestQuery;
use Illuminate\Console\Command;

class GenerateViniTestQueries extends Command
{
    protected $signature = 'vini:generate-test-queries {--persist}';

    protected $description = 'Generate a reusable Vini AI test query corpus.';

    public function handle(): int
    {
        $groups = [
            ['query' => 'haryana ka cm kon h', 'intent' => 'CURRENT_AFFAIRS', 'grounding' => true, 'language' => 'hinglish', 'tags' => ['sample']],
            ['query' => 'pital ki nagri kise kahte hn', 'intent' => 'EXAM_SUBJECT', 'grounding' => false, 'language' => 'hinglish', 'tags' => ['sample']],
            ['query' => 'Haryana me panipat ladayi kab huyi thi', 'intent' => 'EXAM_SUBJECT', 'grounding' => false, 'language' => 'hinglish', 'tags' => ['sample']],
            ['query' => 'ipl kon jitega', 'intent' => 'OFF_TOPIC', 'grounding' => false, 'language' => 'hinglish', 'tags' => ['sample']],
            ['query' => 'meri weakness btao', 'intent' => 'EXAM_SUBJECT', 'grounding' => false, 'language' => 'hinglish', 'tags' => ['sample', 'personalized']],
            ['query' => 'latest current affairs btao', 'intent' => 'CURRENT_AFFAIRS', 'grounding' => true, 'language' => 'hinglish', 'tags' => ['sample']],
            ['query' => 'mock test kaise dena hai', 'intent' => 'APP_FEATURE', 'grounding' => false, 'language' => 'hinglish', 'tags' => ['sample']],
        ];

        $templates = [
            'APP_FEATURE' => ['subscription kaise karu', 'payment failed kya karu', 'app me test kaha milega', 'pdf download kaha hai'],
            'PERSONALIZED_STUDY' => ['mera score kaise badhega', 'aaj ka study plan btao', 'mujhe kis topic par focus karna chahiye', 'revision kaise karu'],
            'CURRENT_AFFAIRS' => ['latest Haryana GK update', 'SSC CGL 2026 exam date', 'iss month ke current affairs btao', 'Haryana me kitne district hn aaj ki date me'],
            'EXAM_SUBJECT' => ['blood relation solve karo', 'average ka formula', 'constitution article 21 kya hai', 'gurugram ka naam pahle kya tha aur konsi city bolte h'],
            'OFF_TOPIC' => ['latest movie ka naam btao', 'pulser ka engine kitne cc ka hota h', 'phone ka price kya hai', 'ipl winner predict karo'],
        ];

        $rows = collect($groups);
        while ($rows->count() < 500) {
            foreach ($templates as $intent => $queries) {
                foreach ($queries as $query) {
                    $expectedIntent = $intent === 'PERSONALIZED_STUDY' ? 'EXAM_SUBJECT' : $intent;
                    $rows->push([
                        'query' => $query,
                        'intent' => $expectedIntent,
                        'grounding' => $intent === 'CURRENT_AFFAIRS',
                        'language' => 'hinglish',
                        'tags' => $intent === 'PERSONALIZED_STUDY' ? ['generated', 'personalized'] : ['generated'],
                    ]);

                    if ($rows->count() >= 500) {
                        break 2;
                    }
                }
            }
        }

        $rows = $rows->take(500)->values();

        if ($this->option('persist') && class_exists(ViniTestQuery::class)) {
            ViniTestQuery::query()->truncate();
            foreach ($rows as $row) {
                ViniTestQuery::query()->create([
                    'query' => $row['query'],
                    'expected_intent' => $row['intent'],
                    'expected_grounding' => $row['grounding'],
                    'language' => $row['language'],
                    'tags' => $row['tags'],
                ]);
            }
        }

        $this->table(['Query', 'Intent', 'Grounding'], $rows->take(20)->map(fn ($row) => [
            $row['query'],
            $row['intent'],
            $row['grounding'] ? 'yes' : 'no',
        ])->all());
        $this->info('Generated '.$rows->count().' Vini test queries.');

        return self::SUCCESS;
    }
}
