<?php

namespace App\Console\Commands;

use App\Http\Controllers\JobsPortalController;
use App\Models\JobRecruitment;
use Illuminate\Console\Command;

class JobsPublicCutoverAuditCommand extends Command
{
    protected $signature = 'jobs:public-cutover-audit';

    protected $description = 'Compare legacy static jobs slugs with DB-backed public recruitments without making changes';

    public function handle(): int
    {
        /** @var JobsPortalController $controller */
        $controller = app(JobsPortalController::class);

        $staticRows = collect($controller->legacyVacancyDetailRecords())
            ->filter(fn (array $row) => filled($row['slug'] ?? null))
            ->keyBy('slug');

        $dbRows = JobRecruitment::query()
            ->with('latestUpdate')
            ->get()
            ->keyBy('slug');

        $matching = 0;
        $missing = [];
        $unpublishedMatches = [];
        $fieldGaps = [];

        foreach ($staticRows as $slug => $staticRow) {
            $dbRow = $dbRows->get($slug);

            if (! $dbRow) {
                $missing[] = $slug;
                continue;
            }

            $matching++;

            if (! $dbRow->is_public || $dbRow->publish_status !== 'Published' || $dbRow->archived_at) {
                $unpublishedMatches[] = $slug;
            }

            $missingFields = collect([
                'title' => blank($dbRow->title),
                'organization' => blank($dbRow->organization_name),
                'short_description' => blank($dbRow->short_description),
                'latest_public_update' => blank($dbRow->latest_public_update_at),
            ])->filter()->keys()->values()->all();

            if ($missingFields !== []) {
                $fieldGaps[$slug] = $missingFields;
            }
        }

        $duplicateDbSlugs = $dbRows
            ->groupBy('slug')
            ->filter(fn ($group) => $group->count() > 1)
            ->keys()
            ->values()
            ->all();

        $this->info('Jobs Public Cutover Audit');
        $this->line('Static slugs: '.$staticRows->count());
        $this->line('DB slugs: '.$dbRows->count());
        $this->line('Matching slugs: '.$matching);
        $this->line('Missing DB matches: '.count($missing));
        $this->line('Unpublished/hidden DB matches: '.count($unpublishedMatches));
        $this->line('DB field gaps: '.count($fieldGaps));
        $this->line('Duplicate DB slugs: '.count($duplicateDbSlugs));

        if ($missing !== []) {
            $this->newLine();
            $this->warn('Missing DB records for static slugs:');
            foreach ($missing as $slug) {
                $this->line('- '.$slug);
            }
        }

        if ($unpublishedMatches !== []) {
            $this->newLine();
            $this->warn('Matching slugs found in DB but not publicly eligible:');
            foreach ($unpublishedMatches as $slug) {
                $this->line('- '.$slug);
            }
        }

        if ($fieldGaps !== []) {
            $this->newLine();
            $this->warn('DB field gaps:');
            foreach ($fieldGaps as $slug => $fields) {
                $this->line('- '.$slug.' -> '.implode(', ', $fields));
            }
        }

        if ($duplicateDbSlugs !== []) {
            $this->newLine();
            $this->warn('Duplicate DB slugs:');
            foreach ($duplicateDbSlugs as $slug) {
                $this->line('- '.$slug);
            }
        }

        return self::SUCCESS;
    }
}
