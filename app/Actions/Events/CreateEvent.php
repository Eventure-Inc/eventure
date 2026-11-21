<?php

namespace App\Actions\Events;

use App\Actions\EventPlanner\PlannerCriteria;
use App\Jobs\GenerateEventBackground;
use App\Models\Connection;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventInvitationNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreateEvent
{
    public function __construct(
        private readonly ResolveEventLocation $resolveLocation,
        private readonly CoverImageRules $coverImageRules,
    ) {}

    /**
     * Create an event hosted by the given user and invite the chosen
     * connections; at least one is required. The event and its
     * invitations are saved together, or not at all. Nothing here needs
     * Gemini: an AI-painted page backdrop is only made when the host asks
     * for one (`ai_background`), after the response is sent, and the
     * event never waits on or fails because of it.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(User $host, array $input): Event
    {

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            ...$this->resolveLocation->rules(),
            ...$this->coverImageRules->rules(),
            'cover_preset' => ['nullable', Rule::in(array_keys(Event::COVER_PRESETS))],
            'theme' => ['nullable', 'string', 'max:255'],
            'ai_background' => ['nullable', 'boolean'],
            'ai_cover' => ['nullable', 'string', 'regex:/^[0-9a-f-]{36}\.(png|jpe?g|webp)$/'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'reminder_offset' => ['required', 'integer', 'min:0'],
            'invitee_ids' => ['required', 'array', 'min:1'],
            'invitee_ids.*' => ['integer', 'distinct'],
        ], [
            'invitee_ids.required' => __('Invite at least one connection.'),
            'invitee_ids.min' => __('Invite at least one connection'),
            ...$this->coverImageRules->messages(),
        ])->validate();

        $inviteeIds = $validated['invitee_ids'];

        if (array_diff($inviteeIds, Connection::acceptedUserIdsFor($host)) !== []) {
            throw ValidationException::withMessages([
                'invitee_ids' => __('You can only invite your connections.'),
            ]);
        }

        $coverImage = $validated['cover_image'] ?? null;
        $coverImagePath = $coverImage instanceof UploadedFile
            ? $coverImage->store('event-covers', 'public')
            : $this->claimAiCover($host, $validated['ai_cover'] ?? null);

        $event = DB::transaction(function () use ($host, $validated, $inviteeIds, $coverImagePath) {
            $event = $host->hostedEvents()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                ...$this->resolveLocation->resolve($validated),
                'cover_image_path' => $coverImagePath ?: null,
                'cover_preset' => $coverImagePath ? null : ($validated['cover_preset'] ?? null),
                'theme' => PlannerCriteria::clean($validated['theme'] ?? null, 255),
                'starts_at' => CarbonImmutable::parse($validated['starts_at'], $host->timezone)->utc(),
                'ends_at' => CarbonImmutable::parse($validated['ends_at'], $host->timezone)->utc(),
                'capacity' => $validated['capacity'] ?? null,
                'reminder_offset' => $validated['reminder_offset'],
            ]);

            foreach ($inviteeIds as $userId) {
                $event->invitations()->create(['user_id' => $userId]);
            }

            return $event;
        });

        if ($validated['ai_background'] ?? false) {
            GenerateEventBackground::dispatchAfterResponse($event->id);
        }

        if ($inviteeIds !== []) {
            Notification::send(User::whereIn('id', $inviteeIds)->get(), new EventInvitationNotification($event));
        }

        return $event;
    }

    /**
     * Move a cover the AI planner generated for this host out of their
     * drafts and into the event covers. A missing draft (expired, or not
     * this host's) is ignored rather than blocking the event, which then
     * falls back to its preset.
     */
    private function claimAiCover(User $host, ?string $draftName): ?string
    {
        if ($draftName === null) {
            return null;
        }

        $disk = Storage::disk('public');
        $draftPath = Event::AI_COVER_DRAFTS_DIRECTORY."/{$host->id}/{$draftName}";

        if (! $disk->exists($draftPath)) {
            return null;
        }

        $coverPath = "event-covers/{$draftName}";
        $disk->move($draftPath, $coverPath);

        return $coverPath;
    }
}
