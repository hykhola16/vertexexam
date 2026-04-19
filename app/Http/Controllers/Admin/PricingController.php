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
            'price' => ['required', 'integer'],
            'discount_price' => ['nullable', 'integer'],
            'duration_days' => ['required', 'integer'],
            'features' => ['nullable', 'string'],
        ]);

        PricingPlan::create($data + [
            'features' => collect(explode("\n", trim((string) ($data['features'] ?? ''))))->filter()->values(),
        ]);

        return back()->with('status', 'Pricing plan saved.');
    }
}
