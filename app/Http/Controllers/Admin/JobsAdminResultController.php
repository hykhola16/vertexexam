<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreJobRecruitmentResultRequest;
use App\Http\Requests\Admin\UpdateJobRecruitmentResultRequest;
use App\Models\JobRecruitment;
use App\Models\JobRecruitmentResult;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class JobsAdminResultController extends Controller
{
    public function __construct(private readonly RecruitmentLifecycleService $lifecycleService)
    {
    }

    public function store(StoreJobRecruitmentResultRequest $request, JobRecruitment $recruitment): RedirectResponse
    {
        $this->authorize('update', $recruitment);

        $this->lifecycleService->upsertResult($recruitment, $request->validated(), $request->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'results-cutoff'])->with('status', 'Result record saved successfully.');
    }

    public function update(UpdateJobRecruitmentResultRequest $request, JobRecruitment $recruitment, JobRecruitmentResult $result): RedirectResponse
    {
        $this->authorize('update', $recruitment);
        throw_if((int) $result->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->upsertResult($recruitment, $request->validated(), $request->user(), $result);

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'results-cutoff'])->with('status', 'Result record updated successfully.');
    }

    public function destroy(JobRecruitment $recruitment, JobRecruitmentResult $result): RedirectResponse
    {
        $this->authorize('delete', $recruitment);
        throw_if((int) $result->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->deleteResult($recruitment, $result, request()->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'results-cutoff'])->with('status', 'Result record removed successfully.');
    }
}
