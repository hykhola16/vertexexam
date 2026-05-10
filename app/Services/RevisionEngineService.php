<?php

namespace App\Services;

use App\Models\User;

class RevisionEngineService
{
    public function __construct(
        protected RevisionService $revisionService,
    ) {
    }

    public function queue(User $user): array
    {
        return $this->revisionService->queue($user);
    }

    public function forUser(User $user): array
    {
        return $this->queue($user);
    }

    public function buildQueue(User $user): array
    {
        return $this->queue($user);
    }

    public function getQueue(User $user): array
    {
        return $this->queue($user);
    }
}
