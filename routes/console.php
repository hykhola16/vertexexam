<?php

use App\Console\Commands\AggregateJobNotificationAnalyticsCommand;
use App\Console\Commands\BuildViniWeeklyInsightsCommand;
use App\Console\Commands\CheckSystemHealthCommand;
use App\Console\Commands\CleanupJobNotificationAnalyticsCommand;
use App\Console\Commands\DispatchScheduledJobNotificationCampaignsCommand;
use App\Console\Commands\EvaluateJobNotificationHealthCommand;
use App\Console\Commands\ExpirePartnerReferralsCommand;
use App\Console\Commands\ProcessAccountDeletionRequestsCommand;
use App\Console\Commands\ReconcileAlternativeBillingReportsCommand;
use App\Console\Commands\ReconcileJobNotificationCampaignsCommand;
use App\Console\Commands\RefillViniCreditsCommand;
use App\Console\Commands\RescueStaleQueueCommand;
use App\Console\Commands\RetryJobNotificationDeliveriesCommand;
use App\Console\Commands\SyncPartnerPlayBillingRefundsCommand;
use App\Models\User;
use App\Models\WhatsAppLog;
use App\Services\CoverageGapService;
use App\Services\GlobalWeaknessService;
use App\Services\WeaknessMaintenanceService;
use App\Services\WhatsApp\WhatsAppDiagnosticsService;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('weakness:rebuild {user? : User ID or email}', function (?string $user = null) {
    $users = $user
        ? User::query()
            ->where('id', $user)
            ->orWhere('email', $user)
            ->get()
        : User::query()->where('role', 'student')->get();

    if ($users->isEmpty()) {
        $this->error('No matching users found.');

        return;
    }

    $service = app(WeaknessMaintenanceService::class);

    foreach ($users as $user) {
        $result = $service->rebuildForUser($user);
        $this->info(sprintf(
            '%s -> attempts processed: %d, global rows: %d',
            $user->email,
            $result['attempts_processed'],
            $result['global_rows']
        ));
    }
})->purpose('Rebuild taxonomy weakness and coverage data for students');

Artisan::command('weakness:report {user : User ID or email}', function (string $user) {
    $user = User::query()
        ->where('id', $user)
        ->orWhere('email', $user)
        ->first();

    if (! $user) {
        $this->error('User not found.');

        return;
    }

    $maintenance = app(WeaknessMaintenanceService::class);
    $maintenance->rebuildForUser($user);

    $this->line('ALL MASTER TOPICS LIST');
    foreach ($maintenance->allTopicsListForUser($user) as $topic) {
        $this->line(sprintf('%d -> %s', $topic->id, $topic->name));
    }

    $this->newLine();
    $this->line('TOP GLOBAL WEAK AREAS');

    $rows = app(GlobalWeaknessService::class)->topWeakTopicsForUser(
        $user,
        (int) config('global_weakness.reports.top_limit', 50)
    );

    foreach ($rows as $row) {
        $this->line(sprintf(
            '%s | Global Weakness = %.2f | Normalized = %.2f | Evidence = %.2f | Final Rank = %.2f',
            data_get($row, 'topic.master_topic_name') ?: ($row->topic?->name ?? ('Category '.$row->topic_id)),
            $row->global_weakness,
            $row->normalized_weakness,
            $row->evidence,
            $row->final_rank
        ));
    }
})->purpose('Print all master topics and top global weakness rows for a user');

Artisan::command('coverage-gap:report {user : User ID or email} {--subject=} {--limit=20}', function (string $user) {
    $user = User::query()
        ->where('id', $user)
        ->orWhere('email', $user)
        ->first();

    if (! $user) {
        $this->error('User not found.');

        return;
    }

    $maintenance = app(WeaknessMaintenanceService::class);
    $maintenance->rebuildForUser($user);

    $subjectId = $this->option('subject') ? (int) $this->option('subject') : null;
    $limit = max(1, (int) $this->option('limit'));
    $coverage = app(CoverageGapService::class)->getCoverageGap($user, $subjectId);
    $rows = collect($coverage['ranked_topics'] ?? [])->take($limit);

    if ($rows->isEmpty()) {
        $this->line((string) ($coverage['message'] ?? 'No eligible coverage-gap topics found.'));

        return;
    }

    foreach ($rows as $row) {
        $this->line(sprintf(
            '%s | Master = %s | Subject = %s | Days Since = %d | Weakness = %.2f | Practiced = %d | Final Score = %.4f',
            $row['topic_name'] ?? ('Category '.$row['topic_id']),
            $row['master_topic_name'] ?? 'N/A',
            $row['subject_name'] ?? 'N/A',
            (int) ($row['days_since'] ?? 0),
            (float) ($row['weakness'] ?? 0),
            (int) ($row['questions_practiced'] ?? 0),
            (float) ($row['final_score'] ?? 0)
        ));
    }
})->purpose('Print top taxonomy coverage-gap categories for a user');

Artisan::command('discovery-lane:report {user : User ID or email} {--subject=} {--limit=20}', function (string $user) {
    $user = User::query()
        ->where('id', $user)
        ->orWhere('email', $user)
        ->first();

    if (! $user) {
        $this->error('User not found.');

        return;
    }

    $maintenance = app(WeaknessMaintenanceService::class);
    $maintenance->rebuildForUser($user);

    $subjectId = $this->option('subject') ? (int) $this->option('subject') : null;
    $limit = max(1, (int) $this->option('limit'));
    $rows = collect(app(CoverageGapService::class)->getDiscoveryLane($user, $subjectId)['ranked_topics'] ?? [])->take($limit);

    if ($rows->isEmpty()) {
        $this->line("Great! You've already touched all available topics. Use coverage gap for revision now.");

        return;
    }

    foreach ($rows as $row) {
        $this->line(sprintf(
            '%s | Master = %s | Subject = %s | Questions Available = %d | Weakness = %.2f | Final Score = %.4f',
            $row['topic_name'] ?? ('Category '.$row['topic_id']),
            $row['master_topic_name'] ?? 'N/A',
            $row['subject_name'] ?? 'N/A',
            (int) ($row['questions_available'] ?? 0),
            (float) ($row['weakness'] ?? 0),
            (float) ($row['final_score'] ?? 0)
        ));
    }
})->purpose('Print top discovery categories for a user');

Artisan::command('whatsapp:reminders {--dry-run}', function () {
    $dryRun = (bool) $this->option('dry-run');
    $manager = app(WhatsAppManager::class);
    $today = now()->startOfDay();
    $sent = 0;
    $skipped = 0;

    $trialUsers = User::query()
        ->where('role', 'student')
        ->whereNotNull('phone')
        ->whereNotNull('trial_ends_at')
        ->whereDate('trial_ends_at', '>=', $today)
        ->get();

    foreach ($trialUsers as $user) {
        $daysLeft = $today->diffInDays($user->trial_ends_at->copy()->startOfDay(), false);

        if (! in_array($daysLeft, [1, 2], true)) {
            continue;
        }

        $alreadySent = WhatsAppLog::query()
            ->where('user_id', $user->id)
            ->where('template_name', 'vertex_trial_ending')
            ->whereDate('created_at', $today)
            ->exists();

        if ($alreadySent) {
            $skipped++;

            continue;
        }

        if ($dryRun) {
            $this->line(sprintf('[DRY RUN] Trial reminder -> %s (%d day(s) left)', $user->email, $daysLeft));
            $sent++;

            continue;
        }

        $log = $manager->sendTrialEnding($user, $daysLeft);

        $log?->status === 'sent' ? $sent++ : $skipped++;
    }

    $premiumUsers = User::query()
        ->where('role', 'student')
        ->whereNotNull('phone')
        ->whereNotNull('premium_ends_at')
        ->get();

    foreach ($premiumUsers as $user) {
        $daysLeft = $today->diffInDays($user->premium_ends_at->copy()->startOfDay(), false);

        if (! in_array($daysLeft, [1, 3], true)) {
            continue;
        }

        $alreadySent = WhatsAppLog::query()
            ->where('user_id', $user->id)
            ->where('template_name', 'vertex_plan_expiry')
            ->whereDate('created_at', $today)
            ->exists();

        if ($alreadySent) {
            $skipped++;

            continue;
        }

        if ($dryRun) {
            $this->line(sprintf('[DRY RUN] Plan expiry reminder -> %s (%d day(s) left)', $user->email, $daysLeft));
            $sent++;

            continue;
        }

        $log = $manager->sendPlanExpiry($user);

        $log?->status === 'sent' ? $sent++ : $skipped++;
    }

    $this->info(sprintf('WhatsApp reminders complete. Sent/queued: %d | Skipped/failed: %d', $sent, $skipped));
})->purpose('Send WhatsApp trial-ending and plan-expiry reminders');

Artisan::command('whatsapp:diagnose {provider=msg91}', function (string $provider) {
    $diagnostics = app(WhatsAppDiagnosticsService::class)->diagnose($provider);

    $statusLabel = fn (bool $pass) => $pass ? 'PASS' : 'FAIL';

    $this->line('WhatsApp Diagnostics');
    $this->line('Provider: '.($diagnostics['active_provider'] ?: 'none'));
    $this->line('Requested Provider: '.($diagnostics['provider_argument'] ?: 'none'));
    $this->line('Endpoint: '.($diagnostics['endpoint'] ?: '(empty)'));
    $this->line('Sender ID: '.($diagnostics['sender_id'] ?: '(empty)'));
    $this->line('Auth Key: '.($diagnostics['auth_key'] ?: '(empty)'));
    $this->newLine();

    $this->line(sprintf(
        'DNS (control.msg91.com): %s%s',
        $statusLabel((bool) $diagnostics['dns']['pass']),
        filled($diagnostics['dns']['error'] ?? null) ? ' | '.$diagnostics['dns']['error'] : ''
    ));
    if (! empty($diagnostics['dns']['records'])) {
        $this->line('Resolved IPs: '.implode(', ', $diagnostics['dns']['records']));
    }

    $this->line(sprintf(
        'cURL: %s | version=%s | ssl=%s%s',
        $statusLabel((bool) $diagnostics['curl']['pass']),
        $diagnostics['curl']['version'] ?: 'n/a',
        $diagnostics['curl']['ssl_version'] ?: 'n/a',
        filled($diagnostics['curl']['error'] ?? null) ? ' | '.$diagnostics['curl']['error'] : ''
    ));
    $this->line(sprintf(
        'OpenSSL: %s | %s%s',
        $statusLabel((bool) $diagnostics['openssl']['pass']),
        $diagnostics['openssl']['version_text'] ?: 'version unavailable',
        filled($diagnostics['openssl']['error'] ?? null) ? ' | '.$diagnostics['openssl']['error'] : ''
    ));

    $this->newLine();
    $this->line(sprintf(
        'Laravel Http timeout: connect=%ss total=%ss',
        $diagnostics['timeouts']['connect_timeout_seconds'] ?? 'n/a',
        $diagnostics['timeouts']['timeout_seconds'] ?? 'n/a'
    ));

    foreach ($diagnostics['targets'] as $label => $target) {
        $prettyLabel = match ($label) {
            'control_root' => 'control.msg91.com',
            'api_root' => 'api.msg91.com',
            default => 'configured endpoint',
        };

        $this->newLine();
        $this->line('Target: '.$prettyLabel);
        $this->line('URL: '.$target['url']);
        $this->line(sprintf(
            'TCP 443: %s%s',
            $statusLabel((bool) ($target['tcp']['pass'] ?? false)),
            filled($target['tcp']['error'] ?? null)
                ? ' | '.$target['tcp']['error']
                : ' | elapsed='.$target['tcp']['elapsed_ms'].'ms'
        ));
        $this->line(sprintf(
            'HTTPS GET: %s%s',
            $statusLabel((bool) ($target['https']['pass'] ?? false)),
            filled($target['https']['error'] ?? null)
                ? ' | '.$target['https']['error']
                : ' | status='.($target['https']['http_status'] ?? 'n/a').' | elapsed='.($target['https']['elapsed_ms'] ?? 'n/a').'ms'
        ));

        if (filled($target['https']['exception_class'] ?? null)) {
            $this->line('Exception Class: '.$target['https']['exception_class']);
        }
        if (filled($target['https']['curl_errno'] ?? null)) {
            $this->line('cURL errno: '.$target['https']['curl_errno']);
        }
        if (filled($target['https']['http_status'] ?? null)) {
            $this->line('HTTP status: '.$target['https']['http_status']);
        }
        if (filled($target['https']['response_body_preview'] ?? null)) {
            $this->line('Response body: '.$target['https']['response_body_preview']);
        }
    }

    $this->newLine();
    $this->info('Final verdict: '.$diagnostics['final_verdict']);
})->purpose('Diagnose Laravel-to-provider network connectivity for WhatsApp integrations');

Artisan::command('whatsapp:cleanup-otp-logs {--days=}', function () {
    $days = max(7, (int) ($this->option('days') ?: config('services.whatsapp.otp_log_retention_days', 14)));
    $deleted = WhatsAppLog::query()
        ->where('template_name', 'vertex_otp_register')
        ->where('created_at', '<', now()->subDays($days))
        ->delete();

    $this->info(sprintf('Deleted %d OTP WhatsApp log(s) older than %d day(s).', $deleted, $days));
})->purpose('Delete old OTP-related WhatsApp logs after the configured retention window');

Schedule::command(CheckSystemHealthCommand::class)->everyMinute();
Schedule::command(RescueStaleQueueCommand::class)->everyMinute()->withoutOverlapping();
Schedule::command(ProcessAccountDeletionRequestsCommand::class)->hourly();
Schedule::command(ExpirePartnerReferralsCommand::class)->dailyAt('01:30');
Schedule::command(SyncPartnerPlayBillingRefundsCommand::class)->dailyAt('02:15');
Schedule::command('backups:create-full-system --scheduled --label="Daily automated backup"')->dailyAt('02:00');
Schedule::command(DispatchScheduledJobNotificationCampaignsCommand::class)->everyFiveMinutes();
Schedule::command(RetryJobNotificationDeliveriesCommand::class)->everyTenMinutes();
Schedule::command(ReconcileAlternativeBillingReportsCommand::class)
    ->everyTenMinutes()
    ->withoutOverlapping(15)
    ->onOneServer();
Schedule::command(ReconcileJobNotificationCampaignsCommand::class)->everyFiveMinutes();
Schedule::command(AggregateJobNotificationAnalyticsCommand::class)->hourly();
Schedule::command(EvaluateJobNotificationHealthCommand::class)->everyFiveMinutes();
Schedule::command(CleanupJobNotificationAnalyticsCommand::class)->weeklyOn(1, '03:15');
Schedule::command(RefillViniCreditsCommand::class)->dailyAt('01:00');
Schedule::command(BuildViniWeeklyInsightsCommand::class)->weeklyOn(1, '02:00');
Schedule::command('whatsapp:cleanup-otp-logs')->dailyAt('03:45');
