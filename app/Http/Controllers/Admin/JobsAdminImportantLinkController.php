<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRecruitmentImportantLinkRequest;
use App\Http\Requests\Admin\UpdateRecruitmentImportantLinkRequest;
use App\Models\JobRecruitment;
use App\Models\JobRecruitmentImportantLink;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class JobsAdminImportantLinkController extends Controller
{
    public function __construct(private readonly RecruitmentLifecycleService $lifecycleService)
    {
    }

    public function store(StoreRecruitmentImportantLinkRequest $request, JobRecruitment $recruitment): RedirectResponse
    {
        $this->authorize('update', $recruitment);

        $this->lifecycleService->upsertRecruitmentImportantLink($recruitment, $request->validated(), $request->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'important-links'])->with('status', 'Important link saved successfully.');
    }

    public function update(UpdateRecruitmentImportantLinkRequest $request, JobRecruitment $recruitment, JobRecruitmentImportantLink $link): RedirectResponse
    {
        $this->authorize('update', $recruitment);
        throw_if((int) $link->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->upsertRecruitmentImportantLink($recruitment, $request->validated(), $request->user(), $link);

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'important-links'])->with('status', 'Important link updated successfully.');
    }

    public function destroy(JobRecruitment $recruitment, JobRecruitmentImportantLink $link): RedirectResponse
    {
        $this->authorize('delete', $recruitment);
        throw_if((int) $link->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->deleteRecruitmentImportantLink($recruitment, $link, request()->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'important-links'])->with('status', 'Important link removed successfully.');
    }
}
