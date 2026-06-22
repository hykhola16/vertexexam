<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdmitCardRequest;
use App\Http\Requests\Admin\UpdateAdmitCardRequest;
use App\Models\JobRecruitment;
use App\Models\JobRecruitmentAdmitCard;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class JobsAdminAdmitCardController extends Controller
{
    public function __construct(private readonly RecruitmentLifecycleService $lifecycleService)
    {
    }

    public function store(StoreAdmitCardRequest $request, JobRecruitment $recruitment): RedirectResponse
    {
        $this->authorize('update', $recruitment);

        $this->lifecycleService->upsertAdmitCard($recruitment, $request->validated(), $request->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'admit-cards'])->with('status', 'Admit card saved successfully.');
    }

    public function update(UpdateAdmitCardRequest $request, JobRecruitment $recruitment, JobRecruitmentAdmitCard $admitCard): RedirectResponse
    {
        $this->authorize('update', $recruitment);
        throw_if((int) $admitCard->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->upsertAdmitCard($recruitment, $request->validated(), $request->user(), $admitCard);

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'admit-cards'])->with('status', 'Admit card updated successfully.');
    }

    public function destroy(JobRecruitment $recruitment, JobRecruitmentAdmitCard $admitCard): RedirectResponse
    {
        $this->authorize('delete', $recruitment);
        throw_if((int) $admitCard->recruitment_id !== (int) $recruitment->id, NotFoundHttpException::class);

        $this->lifecycleService->deleteAdmitCard($recruitment, $admitCard, request()->user());

        return redirect()->route('jobs.admin.edit', ['recruitment' => $recruitment, 'tab' => 'admit-cards'])->with('status', 'Admit card removed successfully.');
    }
}
