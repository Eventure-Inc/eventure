<?php

namespace App\Http\Controllers;

use App\Actions\Calendar\BuildIcsFeed;
use App\Models\User;
use Illuminate\Http\Response;

class CalendarFeedController extends Controller
{
    /**
     * Serve a user's personal calendar as a subscribable iCalendar feed,
     * identified by their calendar feed token rather than a session.
     */
    public function show(string $token, BuildIcsFeed $action): Response
    {
        $user = User::where('calendar_feed_token', $token)->firstOrFail();

        return response($action->build($user))
            ->header('Content-Type', 'text/calendar; charset=utf-8');
    }
}
