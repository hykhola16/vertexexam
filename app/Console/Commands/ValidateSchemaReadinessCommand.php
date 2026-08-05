<?php

namespace App\Console\Commands;

use App\Services\Operations\ProductionInfrastructureAuditService;
use Illuminate\Console\Command;

class ValidateSchemaReadinessCommand extends Command
{
    protected $signature = 'ops:validate-schema {--strict : Reserved for parity with deployment validators; schema failures always return non-zero}';

    protected $description = 'Validate database connectivity, migration completeness, and critical production schema objects.';

    public function handle(ProductionInfrastructureAuditService $auditService): int
    {
        $report = $auditService->schemaAudit();
        $rows = collect($report['checks'])
            ->map(fn (array $check) => [
                strtoupper((string) $check['group']),
                $check['label'],
                strtoupper((string) $check['status']),
                $check['message'],
            ])
            ->all();

        $this->table(['Group', 'Check', 'Status', 'Details'], $rows);
        $this->newLine();
        $this->line('Checked at: '.$report['checked_at']);
        $this->line('Overall status: '.strtoupper((string) $report['status']));

        if ($report['status'] !== 'pass') {
            $this->warn('Schema readiness validation did not pass.');

            return self::FAILURE;
        }

        $this->info('Schema readiness validation passed.');

        return self::SUCCESS;
    }
}
