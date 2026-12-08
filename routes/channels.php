<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return (int) $user->id === $id;
});

Broadcast::channel('caps.clinical-queue', function (User $user): bool {
    return $user->isActive() && Gate::forUser($user)->any(['access-triage', 'access-doctor']);
});

Broadcast::channel('caps.epidemiology', function (User $user): bool {
    return $user->isActive() && Gate::forUser($user)->allows('view-epidemiology');
});
