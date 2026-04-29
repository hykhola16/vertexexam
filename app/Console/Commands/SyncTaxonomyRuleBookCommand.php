<?php

namespace App\Console\Commands;

use App\Services\TaxonomyRuleBookSyncService;
use Illuminate\Console\Command;

class SyncTaxonomyRuleBookCommand extends Command
{
    protected $signature = 'taxonomy:sync-rule-book
        {--document=artifacts/category_rule_book_docx/word/document.xml : Path to the extracted document.xml file}
        {--exam=hssc-group-d : Target taxonomy exam slug}
        {--prune : Delete stale subjects, master topics, and category topics under the target exam}';

    protected $description = 'Sync the taxonomy-v2 workspace from the HSSC Group D category rule book';

    public function handle(TaxonomyRuleBookSyncService $service): int
    {
        $result = $service->sync(
            base_path((string) $this->option('document')),
            (string) $this->option('exam'),
            (bool) $this->option('prune')
        );

        $this->info(sprintf(
            'Synced %s: %d subjects, %d master topics, %d category topics.',
            $result['exam'],
            $result['subjects'],
            $result['master_topics'],
            $result['category_topics']
        ));

        return self::SUCCESS;
    }
}
