<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('event.{event}', function (User $user, Event $event) {
    return Gate::forUser($user)->allows('view', $event);
});
