<?php

namespace App\Http\Controllers;

use App\Actions\EventPlanner\FetchPlacePhoto;
use App\Actions\EventPlanner\GenerateEventCover;
use App\Actions\EventPlanner\GenerateThemeImage;
use App\Actions\EventPlanner\InterpretPlannerMessage;
use App\Actions\EventPlanner\ReverseGeocodeLocation;
use App\Actions\EventPlanner\SearchVenues;
use App\Actions\EventPlanner\SuggestEventDetails;
use App\Actions\EventPlanner\ThemeSuggestion;
use App\Actions\EventPlanner\Venue;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * JSON endpoints behind the create-event modal's "Help me choose" route.
 * Nothing here creates an event: the modal submits the finished form to
 * EventController@store like any other event.
 */
class EventPlannerController extends Controller
{
    /**
     * Answer the host's latest planner message, and show real venues from
     * Google Places when Gemini has enough to search for. Coordinates from
     * the browser's geolocation, if given, bias that search toward the
     * host and fill in the area when they haven't typed one themselves.
     */
    public function message(
        Request $request,
        InterpretPlannerMessage $interpret,
        SearchVenues $searchVenues,
        ReverseGeocodeLocation $reverseGeocode,
    ): JsonResponse {
        $coordinates = Validator::make($request->only(['latitude', 'longitude']), [
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ])->validate();

        $latitude = isset($coordinates['latitude']) ? (float) $coordinates['latitude'] : null;
        $longitude = isset($coordinates['longitude']) ? (float) $coordinates['longitude'] : null;

        $input = $request->only(['messages', 'criteria', 'theme']);

        if ($latitude !== null && $longitude !== null && empty($input['criteria']['area'] ?? null)) {
            $area = $reverseGeocode->resolve($latitude, $longitude);

            if ($area !== null) {
                $input['criteria']['area'] = $area;
            }
        }

        $answer = $interpret->interpret($input);

        $venues = null;
        $venueNotice = null;

        if ($answer['search_query'] !== null) {
            try {
                $venues = array_map(
                    fn (Venue $venue) => $venue->toArray(),
                    $searchVenues->search($answer['search_query'], $latitude, $longitude),
                );
            } catch (HttpException $exception) {
                $venueNotice = $exception->getMessage();
            }
        }

        return response()->json([
            'reply' => $answer['reply'],
            'criteria' => $answer['criteria']->toArray(),
            'themes' => array_map(fn (ThemeSuggestion $theme) => $theme->toArray(), $answer['themes']),
            'searchQuery' => $answer['search_query'],
            'venues' => $venues,
            'venueNotice' => $venueNotice,
        ]);
    }

    /**
     * Suggest a title, description and cover theme for the planned event.
     */
    public function details(Request $request, SuggestEventDetails $suggest): JsonResponse
    {
        $details = $suggest->suggest($request->only(['messages', 'criteria', 'venue']));

        return response()->json([
            'title' => $details['title'],
            'description' => $details['description'],
            'coverTheme' => $details['cover_theme'],
            'coverPreset' => $details['cover_preset'],
        ]);
    }

    /**
     * Generate a cover photo for the event's theme.
     */
    public function cover(Request $request, GenerateEventCover $generate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($generate->generate($user, $request->only(['theme', 'fresh'])));
    }

    /**
     * Get (drawing them the first time, all at once) the illustrations for
     * a set of theme cards.
     */
    public function themeImages(Request $request, GenerateThemeImage $generate): JsonResponse
    {
        return response()->json(['images' => $generate->generate($request->only(['subjects']))]);
    }

    /**
     * Send the browser to a venue photo without exposing the server key.
     */
    public function photo(Request $request, FetchPlacePhoto $fetchPhoto): RedirectResponse
    {
        return redirect()->away($fetchPhoto->url((string) $request->query('name', '')));
    }
}
