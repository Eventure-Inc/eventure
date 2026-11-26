<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\EmailInviteController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventInvitationController;
use App\Http\Controllers\EventPlannerController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InviteLinkController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('home');

Route::get('/profile', [ProfileController::class, 'edit'])
    ->middleware(['auth', 'verified'])
    ->name('profile.edit');

Route::delete('/profile', [ProfileController::class, 'destroy'])
    ->middleware('auth')
    ->name('profile.destroy');

Route::get('/calendar', [CalendarController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('calendar.index');

Route::get('/calendar/events', [CalendarController::class, 'events'])
    ->middleware(['auth', 'verified'])
    ->name('calendar.events');

Route::get('/admin/users', [AdminUserController::class, 'index'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.users.index');

Route::post('/admin/users', [AdminUserController::class, 'store'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.users.store');

Route::patch('/admin/users/{user}', [AdminUserController::class, 'update'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.users.update');

Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.users.destroy');

Route::post('/admin/users/{user}/lock', [AdminUserController::class, 'lock'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.users.lock');

Route::delete('/admin/users/{user}/lock', [AdminUserController::class, 'unlock'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.users.unlock');

Route::post('/admin/users/{user}/impersonate', [ImpersonationController::class, 'store'])
    ->middleware(['auth', 'verified', 'admin'])
    ->name('impersonation.start');

// Not 'admin'-gated: during impersonation, the authenticated user IS the
// (non-admin) target, so an admin-only route would 403 the very action
// meant to undo that.
Route::delete('/impersonation', [ImpersonationController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('impersonation.stop');

Route::get('/people', [PeopleController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('people.index');

Route::get('/people/invites', [PeopleController::class, 'invites'])
    ->middleware(['auth', 'verified'])
    ->name('people.invites');

Route::get('/notifications', [NotificationsController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('notifications.index');

Route::post('/notifications/dismiss-all', [NotificationsController::class, 'dismissAll'])
    ->middleware(['auth', 'verified'])
    ->name('notifications.dismissAll');

Route::post('/notifications/{notification}/read', [NotificationsController::class, 'markRead'])
    ->middleware(['auth', 'verified'])
    ->name('notifications.read');

Route::post('/connections', [ConnectionController::class, 'store'])
    ->middleware(['auth', 'verified', 'throttle:connections-email'])
    ->name('connections.store');

Route::post('/connections/{connection}/accept', [ConnectionController::class, 'accept'])
    ->middleware(['auth', 'verified'])
    ->name('connections.accept');

Route::post('/connections/{connection}/decline', [ConnectionController::class, 'decline'])
    ->middleware(['auth', 'verified'])
    ->name('connections.decline');

Route::post('/connections/{connection}/dismiss', [ConnectionController::class, 'dismiss'])
    ->middleware(['auth', 'verified'])
    ->name('connections.dismiss');

Route::post('/events', [EventController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('events.store');

Route::post('/event-planner/messages', [EventPlannerController::class, 'message'])
    ->middleware(['auth', 'verified', 'throttle:event-planner'])
    ->name('event-planner.message');

Route::post('/event-planner/details', [EventPlannerController::class, 'details'])
    ->middleware(['auth', 'verified', 'throttle:event-planner'])
    ->name('event-planner.details');

Route::post('/event-planner/cover', [EventPlannerController::class, 'cover'])
    ->middleware(['auth', 'verified', 'throttle:event-planner-covers'])
    ->name('event-planner.cover');

Route::post('/event-planner/theme-images', [EventPlannerController::class, 'themeImages'])
    ->middleware(['auth', 'verified', 'throttle:event-planner-theme-images'])
    ->name('event-planner.theme-images');

Route::get('/event-planner/photo', [EventPlannerController::class, 'photo'])
    ->middleware(['auth', 'verified', 'throttle:event-planner-photos'])
    ->name('event-planner.photo');

Route::get('/events/{event}', [EventController::class, 'show'])
    ->middleware(['auth', 'verified'])
    ->name('events.show');

Route::patch('/events/{event}', [EventController::class, 'update'])
    ->middleware(['auth', 'verified'])
    ->name('events.update');

Route::delete('/events/{event}', [EventController::class, 'cancel'])
    ->middleware(['auth', 'verified'])
    ->name('events.cancel');

Route::post('/events/{event}/messages', [MessageController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('events.messages.store');

Route::post('/events/{event}/invitation/accept', [EventInvitationController::class, 'accept'])
    ->middleware(['auth', 'verified'])
    ->name('events.invitation.accept');

Route::post('/events/{event}/invitation/decline', [EventInvitationController::class, 'decline'])
    ->middleware(['auth', 'verified'])
    ->name('events.invitation.decline');

Route::delete('/events/{event}/invitation', [EventInvitationController::class, 'cancel'])
    ->middleware(['auth', 'verified'])
    ->name('events.invitation.cancel');

Route::post('/events/{event}/invitation/dismiss', [EventInvitationController::class, 'dismiss'])
    ->middleware(['auth', 'verified'])
    ->name('events.invitation.dismiss');

Route::post('/events/{event}/chat-read', [EventController::class, 'markChatRead'])
    ->middleware(['auth', 'verified'])
    ->name('events.chat.read');

Route::post('/events/{event}/invitations', [EventInvitationController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('events.invitations.store');

Route::delete('/events/{event}/invitations/{user}', [EventInvitationController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('events.invitations.destroy');

Route::delete('/connections/{connection}/cancel', [ConnectionController::class, 'cancel'])
    ->middleware(['auth', 'verified'])
    ->name('connections.cancel');

Route::delete('/connections/{connection}', [ConnectionController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('connections.destroy');

Route::delete('/email-invites/{emailInvite}', [EmailInviteController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('email-invites.destroy');

// No auth middleware: guests use this link too, on their way to registration.
Route::get('/i/{token}', [InviteLinkController::class, 'show'])
    ->name('invite.show');

// No auth middleware: polled by third-party calendar apps on their own
// schedule, identified by the token itself, not a logged-in session.
Route::get('/calendar/feed/{token}.ics', [CalendarFeedController::class, 'show'])
    ->name('calendar.feed');

// Public: explains Eventure to visitors before they sign up, and to members.
Route::inertia('/help', 'Help')->name('help');
