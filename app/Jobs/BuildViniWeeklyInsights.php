<?php

namespace App\Jobs;

use App\Models\ViniFaqCache;
use App\Models\ViniLog;
use App\Models\ViniReviewQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class BuildViniWeeklyInsights implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(): void
    {
        $pendingFaqs = ViniLog::query()
            ->where('created_at', '>=', now()->subWeek())
            ->whereIn('classification', ['APP_FEATURE', 'OFF_TOPIC'])
            ->whereNotNull('message_preview')
            ->selectRaw('message_preview, classification, COUNT(*) as hits')
            ->groupBy('message_preview', 'classification')
            ->having('hits', '>=', 3)
            ->get();

        foreach ($pendingFaqs as $row) {
            ViniFaqCache::query()->firstOrCreate(
                ['normalized_query_hash' => hash('sha256', mb_strtolower((string) $row->message_preview, 'UTF-8'))],
                [
                    'normalized_query' => $row->message_preview,
                    'answer' => 'Pending admin review',
                    'intent' => $row->classification,
                    'answer_basis' => 'rule',
                    'confidence' => 'medium',
                    'is_active' => false,
                ]
            );
        }

        ViniReviewQueue::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subDays(7))
            ->update(['admin_notes' => DB::raw("COALESCE(admin_notes, 'Weekly insight: pending for review')")]);
    }
}
