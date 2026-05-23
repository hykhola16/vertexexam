<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MarketingAsset;
use App\Services\HomeBannerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HomeBannerController extends Controller
{
    public function index(HomeBannerService $homeBannerService): View
    {
        return view('admin.home-banners.index', [
            'banners' => $homeBannerService->adminAssets(),
            'config' => $homeBannerService->settings(),
            'options' => $homeBannerService->adminOptions(),
        ]);
    }

    public function updateSettings(Request $request, HomeBannerService $homeBannerService): RedirectResponse
    {
        $data = $request->validate([
            'limit' => ['required', 'integer', 'min:1', 'max:8'],
        ]);

        $homeBannerService->saveSettings($data);

        return back()->with('status', 'Home banner settings saved.');
    }

    public function store(Request $request, HomeBannerService $homeBannerService): RedirectResponse
    {
        $data = $this->validatedBannerData($request);

        $homeBannerService->create($data, $request->file('image'));

        return back()->with('status', 'Home banner created.');
    }

    public function update(Request $request, MarketingAsset $marketingAsset, HomeBannerService $homeBannerService): RedirectResponse
    {
        $data = $this->validatedBannerData($request, $marketingAsset);

        $homeBannerService->update($marketingAsset, $data, $request->file('image'));

        return back()->with('status', 'Home banner updated.');
    }

    public function destroy(MarketingAsset $marketingAsset, HomeBannerService $homeBannerService): RedirectResponse
    {
        $homeBannerService->delete($marketingAsset);

        return back()->with('status', 'Home banner deleted.');
    }

    protected function validatedBannerData(Request $request, ?MarketingAsset $asset = null): array
    {
        return $request->validate([
            'title' => [Rule::requiredIf(! $request->boolean('image_only')), 'nullable', 'string', 'max:190'],
            'slug' => [
                'nullable',
                'string',
                'max:190',
                Rule::unique('marketing_assets', 'slug')->ignore($asset?->id),
            ],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'eyebrow' => ['nullable', 'string', 'max:120'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'action_type' => ['nullable', 'string', 'max:80'],
            'action_payload' => ['nullable', 'string', 'max:6000'],
            'focus_value' => ['nullable', 'string', 'max:120'],
            'trend_value' => ['nullable', 'string', 'max:120'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'priority' => ['nullable', 'integer', 'min:-999', 'max:999'],
            'platforms' => ['nullable', 'array'],
            'platforms.*' => ['nullable', 'in:web,app'],
            'plan_types' => ['nullable', 'array'],
            'plan_types.*' => ['nullable', 'in:trial,free,premium'],
            'exam_ids' => ['nullable', 'array'],
            'exam_ids.*' => ['nullable', 'exists:taxonomy_exams,id'],
            'required_states' => ['nullable', 'array'],
            'required_states.*' => ['nullable', Rule::in(array_keys(HomeBannerService::USER_STATE_OPTIONS))],
            'excluded_states' => ['nullable', 'array'],
            'excluded_states.*' => ['nullable', Rule::in(array_keys(HomeBannerService::USER_STATE_OPTIONS))],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:12288'],
            'image_only' => ['nullable', 'boolean'],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
