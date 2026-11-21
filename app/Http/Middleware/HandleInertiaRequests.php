<?php

namespace App\Http\Middleware;

use App\Actions\Events\CoverImageRules;
use App\Models\Connection;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'uploads' => [
                // What the server can really receive, so the cover picker
                // never promises more (and can shrink larger photos first).
                'coverImageMaxBytes' => app(CoverImageRules::class)->maxKilobytes() * 1024,
            ],
            'auth' => [
                'user' => $user,
                'impersonator' => session()->has('impersonator_id')
                    ? User::find(session('impersonator_id'))
                    : null,
            ],
            'notifications' => [
                'count' => fn () => $user === null ? 0 : Connection::pendingRequestsFor($user)->count()
                    + Event::awaitingReplyFor($user)->count()
                    + count(Event::unreadChatsFor($user))
                    + $user->unreadNotifications()->count(),
                'dropdown' => Inertia::optional(fn () => $user === null ? null : [
                    'connectionRequests' => Connection::pendingRequestsFor($user)
                        ->get()
                        ->map(fn (Connection $connection) => [
                            'id' => $connection->id,
                            'name' => $this->fullName($connection->otherUser($user)),
                        ])->values(),
                    'awaitingReply' => Event::awaitingReplyFor($user)
                        ->get(['id', 'name'])
                        ->map(fn (Event $event) => ['id' => $event->id, 'name' => $event->name])
                        ->values(),
                    'unreadChats' => collect(Event::unreadChatsFor($user))
                        ->map(fn (Event $event) => ['id' => $event->id, 'name' => $event->name])
                        ->values(),

                    'activity' => $user->unreadNotifications()
                        ->latest()
                        ->get()
                        ->map(fn (DatabaseNotification $notification) => [
                            'id' => $notification->id,
                            'url' => $this->activityUrl($notification->data),
                            'message' => $notification->data['message'],
                        ])->values(),

                ]),

            ],

            'count' => fn () => $user === null ? 0 : Connection::pendingRequestsFor($user)->count()
                + Event::awaitingReplyFor($user)->count()
                + count(Event::unreadChatsFor($user))
                + $user->unreadNotifications()->count(),

        ];
    }

    private function fullName(User $user): string
    {
        return $user->display_name ?? "{$user->first_name} {$user->last_name}";
    }

    /**
     * Where an activity item in the bell should link to: its own url if
     * it stored one, its event if it has one, or nowhere (shown as plain
     * text, e.g. a revoked invitation the person can no longer open).
     *
     * @param  array<string, mixed>  $data
     */
    private function activityUrl(array $data): ?string
    {
        if (isset($data['url'])) {
            return $data['url'];
        }

        if (isset($data['eventId'])) {
            return route('events.show', $data['eventId'], false);
        }

        return null;
    }
}
