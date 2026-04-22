<?php

use App\Models\User;
use App\Services\CoverageGapService;
use App\Services\GlobalWeaknessService;
use App\Services\WeaknessMaintenanceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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
})->purpose('Rebuild topic performance and global weakness data for students');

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

    $this->line('ALL TOPICS LIST');
    foreach ($maintenance->allTopicsListForUser($user) as $topic) {
        $this->line(sprintf('%d -> %s', $topic->id, $topic->name));
    }

    $this->newLine();
    $this->line('TOP GLOBAL WEAK TOPICS');

    $rows = app(GlobalWeaknessService::class)->topWeakTopicsForUser(
        $user,
        (int) config('global_weakness.reports.top_limit', 50)
    );

    foreach ($rows as $row) {
        $this->line(sprintf(
            '%s | Global Weakness = %.2f | Normalized = %.2f | Evidence = %.2f | Final Rank = %.2f',
            $row->topic?->name ?? ('Topic '.$row->topic_id),
            $row->global_weakness,
            $row->normalized_weakness,
            $row->evidence,
            $row->final_rank
        ));
    }
})->purpose('Print all topics and top global weakness rows for a user');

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
            '%s | Subject = %s | Days Since = %d | Weakness = %.2f | Practiced = %d | Final Score = %.4f',
            $row['topic_name'] ?? ('Topic '.$row['topic_id']),
            $row['subject_name'] ?? 'N/A',
            (int) ($row['days_since'] ?? 0),
            (float) ($row['weakness'] ?? 0),
            (int) ($row['questions_practiced'] ?? 0),
            (float) ($row['final_score'] ?? 0)
        ));
    }
})->purpose('Print top coverage-gap topics for a user');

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
            '%s | Subject = %s | Questions Available = %d | Weakness = %.2f | Final Score = %.4f',
            $row['topic_name'] ?? ('Topic '.$row['topic_id']),
            $row['subject_name'] ?? 'N/A',
            (int) ($row['questions_available'] ?? 0),
            (float) ($row['weakness'] ?? 0),
            (float) ($row['final_score'] ?? 0)
        ));
    }
})->purpose('Print top never-practiced discovery topics for a user');
