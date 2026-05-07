<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AccountDeletionRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'pending');
        $allowedStatuses = ['pending', 'withdrawn', 'processed', 'all'];
        if (! in_array($status, $allowedStatuses, true)) {
            $status = 'pending';
        }

        $query = AccountDeletionRequest::query()
            ->with('user')
            ->latest('requested_at')
            ->latest('id');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $summaryBase = AccountDeletionRequest::query();
        $summary = collect([
            'pending' => (clone $summaryBase)->where('status', 'pending')->count(),
            'withdrawn' => (clone $summaryBase)->where('status', 'withdrawn')->count(),
            'processed' => (clone $summaryBase)->where('status', 'processed')->count(),
            'due_today' => (clone $summaryBase)
                ->where('status', 'pending')
                ->whereDate('scheduled_for', '<=', now()->toDateString())
                ->count(),
        ]);

        return view('admin.account-deletions.index', [
            'requests' => $query->paginate(20)->withQueryString(),
            'status' => $status,
            'filters' => $this->statusFilters($summary),
            'summary' => $summary,
        ]);
    }

    protected function statusFilters(Collection $summary): array
    {
        return [
            ['key' => 'pending', 'label' => 'Pending', 'count' => (int) $summary->get('pending', 0)],
            ['key' => 'withdrawn', 'label' => 'Withdrawn', 'count' => (int) $summary->get('withdrawn', 0)],
            ['key' => 'processed', 'label' => 'Deleted', 'count' => (int) $summary->get('processed', 0)],
            ['key' => 'all', 'label' => 'All', 'count' => (int) $summary->only(['pending', 'withdrawn', 'processed'])->sum()],
        ];
    }
}
