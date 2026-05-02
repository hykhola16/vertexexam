<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('vini.chat.{userId}.{sessionId}', function (User $user, string $userId, string $sessionId) {
    return (string) $user->id === (string) $userId
        && filled($sessionId);
});
