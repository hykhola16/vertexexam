<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MobileAppErrorReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AndroidErrorReportController extends Controller
{
    public function index(Request $request): View
    {
        $filter = (string) $request->query('filter', 'open');

        $query = MobileAppErrorReport::query()->with('user')->latest('last_seen_at');

        if ($filter === 'open') {
            $query->whereNull('reviewed_at');
        } elseif ($filter === 'reviewed') {
            $query->whereNotNull('reviewed_at');
        } elseif ($filter === 'fatal') {
            $query->where('severity', 'fatal');
        } elseif ($filter === 'vini') {
            $query->where('category', 'like', 'vini%');
        } elseif ($filter === 'api') {
            $query->where('category', 'like', 'api%');
        }

        return view('admin.android-errors.index', [
            'filter' => $filter,
            'filters' => [
                'open' => 'Open',
                'all' => 'All',
                'fatal' => 'Fatal',
                'api' => 'API',
                'vini' => 'Vini',
                'reviewed' => 'Reviewed',
            ],
            'reports' => $query->limit(80)->get(),
            'openCount' => MobileAppErrorReport::query()->whereNull('reviewed_at')->count(),
            'fatalCount' => MobileAppErrorReport::query()->whereNull('reviewed_at')->where('severity', 'fatal')->count(),
        ]);
    }

    public function review(MobileAppErrorReport $mobileAppErrorReport): RedirectResponse
    {
        $mobileAppErrorReport->forceFill([
            'reviewed_at' => now(),
        ])->save();

        return back()->with('status', 'Android error report marked as reviewed.');
    }
}
