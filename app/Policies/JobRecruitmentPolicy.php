<?php

namespace App\Policies;

use App\Models\JobRecruitment;
use App\Models\User;

class JobRecruitmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, JobRecruitment $jobRecruitment): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, JobRecruitment $jobRecruitment): bool
    {
        return $user->isAdmin();
    }

    public function publish(User $user, JobRecruitment $jobRecruitment): bool
    {
        return $user->isAdmin();
    }

    public function verify(User $user, JobRecruitment $jobRecruitment): bool
    {
        return $user->isAdmin();
    }

    public function archive(User $user, JobRecruitment $jobRecruitment): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, JobRecruitment $jobRecruitment): bool
    {
        return $user->isAdmin();
    }

    public function forceDelete(User $user, JobRecruitment $jobRecruitment): bool
    {
        return $user->isSuperAdmin();
    }
}
