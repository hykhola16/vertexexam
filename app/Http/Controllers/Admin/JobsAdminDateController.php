<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRecruitmentDateRequest;
use App\Http\Requests\Admin\UpdateRecruitmentDateRequest;
use App\Models\JobRecruitment;
use App\Models\JobRecruitmentDate;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class JobsAdminDateController extends Controller
{
    public function __construct(private readonly RecruitmentLifecycleService $lifecycleService)
    {
    }

    public function store(StoreRecruitmentDateRequest $request, JobRecruitment $recruitment): RedirectResponse
    {
        $this->authorize('update', $recruitment);

        $this->lifecycleService->upsertRecruitmentDate($recruitment, $request->validated(), $request->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'important-dates'])->with('status', 'Important date saved successfully.');
    }

    public function update(UpdateRecruitmentDateRequest $request, JobRecruitment $recruitment, JobRecruitmentDate $date): RedirectResponse
    {
        $this->authorize('update', $recruitment);
        throw_if((int) $date->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->upsertRecruitmentDate($recruitment, $request->validated(), $request->user(), $date);

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'important-dates'])->with('status', 'Important date updated successfully.');
    }

    public function destroy(JobRecruitment $recruitment, JobRecruitmentDate $date): RedirectResponse
    {
        $this->authorize('delete', $recruitment);
        throw_if((int) $date->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->deleteRecruitmentDate($recruitment, $date, request()->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'important-dates'])->with('status', 'Important date removed successfully.');
    }
}
