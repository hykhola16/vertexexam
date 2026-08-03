<?php

namespace App\Console\Commands;

use App\Services\Operations\ProductionInfrastructureAuditService;
use Illuminate\Console\Command;

class ValidateProductionInfrastructureCommand extends Command
{
    protected $signature = 'ops:validate-production {--smoke : Include route and smoke-flow registration checks} {--strict : Treat warnings as failures}';

    protected $description = 'Validate production infrastructure expectations, deployment artifacts, and smoke-route registration without exposing secrets.';

    public function handle(ProductionInfrastructureAuditService $auditService): int
    {
        $report = $auditService->audit((bool) $this->option('smoke'));
        $rows = collect($report['checks'])
            ->map(fn (array $check) => [
                strtoupper((string) $check['group']),
                $check['label'],
                strtoupper((string) $check['status']),
                $check['message'],
            ])
            ->all();

        $this->table(['Group', 'Check', 'Status', 'Details'], $rows);

        $hasFailures = collect($report['checks'])->contains(fn (array $check) => $check['status'] === 'fail');
        $hasWarnings = collect($report['checks'])->contains(fn (array $check) => $check['status'] === 'warn');

        $this->newLine();
        $this->line('Checked at: '.$report['checked_at']);
        $this->line('Overall status: '.strtoupper((string) $report['status']));

        if ($hasFailures || ((bool) $this->option('strict') && $hasWarnings)) {
            $this->warn('Production infrastructure validation did not fully pass.');

            return self::FAILURE;
        }

        $this->info('Production infrastructure validation passed.');

        return self::SUCCESS;
    }
}
