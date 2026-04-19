<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlanAccessRule;
use App\Models\SystemSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'planRules' => PlanAccessRule::all(),
            'settings' => SystemSetting::orderBy('group')->get(),
        ]);
    }

    public function updateRule(Request $request, PlanAccessRule $planAccessRule): RedirectResponse
    {
        $data = $request->validate([
            'daily_mock_limit' => ['required', 'integer'],
            'weekly_mock_limit' => ['required', 'integer'],
            'daily_random_practice_limit' => ['required', 'integer'],
            'daily_subject_practice_limit' => ['required', 'integer'],
            'hard_only' => ['nullable', 'boolean'],
            'ai_enabled' => ['nullable', 'boolean'],
        ]);

        $planAccessRule->update($data);

        return back()->with('status', 'Plan rule updated.');
    }
}
