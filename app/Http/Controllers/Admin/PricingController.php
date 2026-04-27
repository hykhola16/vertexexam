<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\PricingPlan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PricingController extends Controller
{
    public function index(): View
    {
        return view('admin.pricing.index', [
            'plans' => PricingPlan::query()->with('exam')->latest()->get(),
            'exams' => Exam::all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'exam_id' => ['nullable', 'exists:exams,id'],
            'name' => ['required', 'string'],
            'slug' => ['required', 'string', 'unique:pricing_plans,slug'],
            'plan_type' => ['required', 'string'],
            'billing_cycle' => ['required', 'in:monthly,yearly,custom'],
            'price' => ['required', 'integer'],
            'discount_price' => ['nullable', 'integer'],
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'features' => ['nullable', 'string'],
        ]);

        $durationDays = match ($data['billing_cycle']) {
            'monthly' => 30,
            'yearly' => 365,
            default => isset($data['duration_days']) ? (int) $data['duration_days'] : null,
        };

        if (! $durationDays) {
            return back()
                ->withErrors(['duration_days' => 'Custom plan ke liye valid duration days dena zaroori hai.'])
                ->withInput();
        }

        PricingPlan::create(array_merge($data, [
            'duration_days' => $durationDays,
            'features' => collect(explode("\n", trim((string) ($data['features'] ?? ''))))->filter()->values(),
        ]));

        return back()->with('status', 'Pricing plan saved.');
    }
}
