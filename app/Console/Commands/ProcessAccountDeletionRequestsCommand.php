<?php

namespace App\Console\Commands;

use App\Services\AccountDeletionService;
use Illuminate\Console\Command;
use Throwable;

class ProcessAccountDeletionRequestsCommand extends Command
{
    protected $signature = 'accounts:process-deletion-requests {--limit=200 : Maximum number of requests to process per run}';

    protected $description = 'Permanently delete accounts whose scheduled deletion window has elapsed.';

    public function handle(AccountDeletionService $accountDeletionService): int
    {
        try {
            $result = $accountDeletionService->processDueRequests((int) $this->option('limit'));

            $this->info(sprintf(
                'Account deletion requests processed: %d | skipped: %d',
                (int) ($result['processed'] ?? 0),
                (int) ($result['skipped'] ?? 0)
            ));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Account deletion processing failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
