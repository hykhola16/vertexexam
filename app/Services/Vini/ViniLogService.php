<?php

namespace App\Services\Vini;

use App\Jobs\LogViniInteraction;
use App\Models\User;

class ViniLogService
{
    public function dispatch(User $user, array $payload): void
    {
        LogViniInteraction::dispatch($user->id, $payload);
    }
}
