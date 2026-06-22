<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAnswerKeyItemRequest;
use App\Http\Requests\Admin\StoreAnswerKeyReleaseRequest;
use App\Http\Requests\Admin\UpdateAnswerKeyItemRequest;
use App\Http\Requests\Admin\UpdateAnswerKeyReleaseRequest;
use App\Models\JobRecruitment;
use App\Models\JobRecruitmentAnswerKeyItem;
use App\Models\JobRecruitmentAnswerKeyRelease;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class JobsAdminAnswerKeyController extends Controller
{
    public function __construct(private readonly RecruitmentLifecycleService $lifecycleService)
    {
    }

    public function store(StoreAnswerKeyReleaseRequest $request, JobRecruitment $recruitment): RedirectResponse
    {
        $this->authorize('update', $recruitment);

        $this->lifecycleService->upsertAnswerKeyRelease($recruitment, $request->validated(), $request->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'answer-keys'])->with('status', 'Answer key release saved successfully.');
    }

    public function update(UpdateAnswerKeyReleaseRequest $request, JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release): RedirectResponse
    {
        $this->authorize('update', $recruitment);
        throw_if((int) $release->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->upsertAnswerKeyRelease($recruitment, $request->validated(), $request->user(), $release);

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'answer-keys'])->with('status', 'Answer key release updated successfully.');
    }

    public function destroy(JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release): RedirectResponse
    {
        $this->authorize('delete', $recruitment);
        throw_if((int) $release->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->deleteAnswerKeyRelease($recruitment, $release, request()->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'answer-keys'])->with('status', 'Answer key release removed successfully.');
    }

    public function storeItem(StoreAnswerKeyItemRequest $request, JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release): RedirectResponse
    {
        $this->authorize('update', $recruitment);
        throw_if((int) $release->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->upsertAnswerKeyItem($recruitment, $release, $request->validated(), $request->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'answer-keys'])->with('status', 'Answer key shift row saved successfully.');
    }

    public function updateItem(UpdateAnswerKeyItemRequest $request, JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release, JobRecruitmentAnswerKeyItem $item): RedirectResponse
    {
        $this->authorize('update', $recruitment);
        throw_if((int) $release->recruitment_id !== (int) $recruitment->id || (int) $item->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->upsertAnswerKeyItem($recruitment, $release, $request->validated(), $request->user(), $item);

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'answer-keys'])->with('status', 'Answer key shift row updated successfully.');
    }

    public function destroyItem(JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release, JobRecruitmentAnswerKeyItem $item): RedirectResponse
    {
        $this->authorize('delete', $recruitment);
        throw_if((int) $release->recruitment_id !== (int) $recruitment->id || (int) $item->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->deleteAnswerKeyItem($recruitment, $release, $item, request()->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'answer-keys'])->with('status', 'Answer key shift row removed successfully.');
    }
}
