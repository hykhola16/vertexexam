<?php

namespace App\Console\Commands;

use App\Models\Question;
use App\Models\TaxonomyQuestion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ViniSearchHealthCommand extends Command
{
    protected $signature = 'vini:search-health';

    protected $description = 'Check Scout and Meilisearch health for Vini retrieval.';

    public function handle(): int
    {
        $driver = (string) config('scout.driver');
        $host = rtrim((string) config('scout.meilisearch.host'), '/');
        $reachable = false;
        $warning = null;

        if ($driver === '') {
            $warning = 'Scout driver is null or empty.';
        } elseif ($driver === 'meilisearch' && $host !== '') {
            try {
                $response = Http::timeout(2)->get($host.'/health');
                $reachable = $response->successful() && (($response->json('status') ?? null) === 'available');
            } catch (\Throwable $throwable) {
                $warning = $throwable->getMessage();
            }
        }

        $models = [
            [Question::class, (new Question())->searchableAs()],
            [TaxonomyQuestion::class, (new TaxonomyQuestion())->searchableAs()],
        ];

        $sampleCount = 0;
        if ($reachable) {
            try {
                $sampleCount += Question::search('pital ki nagri')->take(5)->get()->count();
                $sampleCount += TaxonomyQuestion::search('pital ki nagri')->take(5)->get()->count();
            } catch (\Throwable $throwable) {
                $warning = $warning ?: $throwable->getMessage();
            }
        }

        $this->table(['Metric', 'Value'], [
            ['scout_driver', $driver !== '' ? $driver : 'null'],
            ['meilisearch_host', $host !== '' ? $host : 'null'],
            ['meilisearch_reachable', $reachable ? 'true' : 'false'],
            ['indexed_models', collect($models)->map(fn (array $row) => $row[0].' => '.$row[1])->implode("\n")],
            ['sample_search_result_count', (string) $sampleCount],
        ]);

        if ($driver === '') {
            $this->warn('Warning: Scout driver is null.');
        }

        if (! $reachable) {
            $this->warn('Scout models are wired but live Meilisearch is not reachable.');
        }

        if ($warning) {
            $this->warn('Warning: '.$warning);
        }

        return self::SUCCESS;
    }
}
