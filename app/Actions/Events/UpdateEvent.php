<?php

namespace App\Actions\Events;

use App\Jobs\SendEventUpdatedNotifications;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\EventCapacityReducedNotification;
use App\Notifications\WaitlistPromotedNotification;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateEvent
{
    public function __construct(
        private readonly PostSystemMessage $postSystemMessage,
        private readonly ResolveEventLocation $resolveLocation,
        private readonly CoverImageRules $coverImageRules,
    ) {}

    /**
     * Update an event's details. If capacity shrinks below the current
     * number of confirmed attendees, the most recently accepted ones are
     * moved to the waitlist and notified. If it grows, the front of the
     * waitlist is promoted into the new room, notified, and announced in
     * the event chat. Any other change to the event's details queues a
     * single notification to attendees, delayed so repeated edits (e.g.
     * fixing a typo) only produce one email.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(Event $event, array $input): Event
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            ...$this->resolveLocation->rules(),
            ...$this->coverImageRules->rules(),
            'cover_preset' => ['nullable', Rule::in(array_keys(Event::COVER_PRESETS))],
            'starts_at' => [
                'required',
                'date',
                function (string $attribute, mixed $value, Closure $fail) use ($event): void {
                    $startsAt = CarbonImmutable::parse($value, $event->host->timezone)->utc();

                    // Block moving the start time into the past, but don't
                    // block re-saving an already-ongoing event that isn't
                    // changing its (now past) start time.
                    if ($startsAt->isPast() && ! $startsAt->eq($event->starts_at)) {
                        $fail('The start time must be in the future.');
                    }
                },
            ],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'reminder_offset' => ['required', 'integer', 'min:0'],
        ], $this->coverImageRules->messages())->validate();

        $validated['location_type'] ??= $event->location_type;

        $coverImage = $validated['cover_image'] ?? null;
        $coverImagePath = $coverImage instanceof UploadedFile
            ? $coverImage->store('event-covers', 'public')
            : null;

        /** @var array{0: Event, 1: bool, 2: Collection<int, EventInvitation>, 3: Collection<int, EventInvitation>, 4: string|null} $result */
        $result = DB::transaction(function () use ($event, $validated, $coverImagePath): array {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $host = $event->host;
            $replacedCoverPath = null;

            if ($coverImagePath || ($validated['cover_preset'] ?? null) !== null) {
                $replacedCoverPath = $event->cover_image_path;
                $event->fill([
                    'cover_image_path' => $coverImagePath ?: null,
                    'cover_preset' => $coverImagePath ? null : $validated['cover_preset'],
                ]);
            }

            $event->fill([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                ...$this->resolveLocation->resolve($validated),
                'starts_at' => CarbonImmutable::parse($validated['starts_at'], $host->timezone)->utc(),
                'ends_at' => CarbonImmutable::parse($validated['ends_at'], $host->timezone)->utc(),
                'capacity' => $validated['capacity'] ?? null,
                'reminder_offset' => $validated['reminder_offset'],
            ]);

            $detailsChanged = $event->isDirty([
                'name',
                'description',
                'location',
                'location_type',
                'place_id',
                'formatted_address',
                'starts_at',
                'ends_at',
                'capacity',
                'reminder_offset',
            ]);
            $capacityChanged = $event->isDirty('capacity');
            $originalCapacity = $event->getOriginal('capacity');
            $newCapacity = $event->capacity;

            if ($detailsChanged) {
                $event->details_updated_at = now();
            }

            // A reminder already sent for the old time/offset doesn't apply
            // to the new one, so re-arm it.
            if ($event->isDirty(['starts_at', 'reminder_offset'])) {
                $event->reminder_sent_at = null;
            }

            $event->save();

            $demoted = new Collection;
            $promoted = new Collection;

            if ($capacityChanged) {
                $goingCount = $event->invitations()->where('status', EventInvitation::STATUS_GOING)->count();

                if ($newCapacity !== null && $newCapacity < $goingCount) {
                    $demoted = $this->demoteOverflow($event, $goingCount - $newCapacity);
                } elseif ($originalCapacity !== null && ($newCapacity === null || $newCapacity > $originalCapacity)) {
                    $room = $newCapacity === null ? null : $newCapacity - $goingCount;

                    if ($room === null || $room > 0) {
                        $promoted = $this->promoteIntoRoom($event, $room);
                    }
                }
            }

            return [$event, $detailsChanged, $demoted, $promoted, $replacedCoverPath];
        });

        [$event, $detailsChanged, $demoted, $promoted, $replacedCoverPath] = $result;

        if ($replacedCoverPath !== null) {
            Storage::disk('public')->delete($replacedCoverPath);
        }

        if ($detailsChanged) {
            SendEventUpdatedNotifications::dispatch($event->id, $event->details_updated_at)
                ->delay(now()->addMinutes(2));
        }

        foreach ($demoted as $invitation) {
            $invitation->user->notify(new EventCapacityReducedNotification($event));
        }

        foreach ($promoted as $invitation) {
            $invitation->user->notify(new WaitlistPromotedNotification($event));
        }

        return $event;
    }

    /**
     * Move the most recently accepted invitees to the waitlist until the
     * overflow is gone, then re-sequence the whole waitlist.
     *
     * @return Collection<int, EventInvitation>
     */
    private function demoteOverflow(Event $event, int $overflow): Collection
    {
        $demoted = $event->invitations()
            ->where('status', EventInvitation::STATUS_GOING)
            ->orderByDesc('responded_at')
            ->limit($overflow)
            ->get();

        foreach ($demoted as $invitation) {
            $invitation->forceFill([
                'status' => EventInvitation::STATUS_WAITLISTED,
                'position' => null,
            ])->save();
        }

        $this->resequenceWaitlist($event);

        return $demoted->load('user');
    }

    /**
     * Promote the front of the waitlist into newly available room, then
     * re-sequence what's left of the waitlist. A null room (capacity
     * raised to unlimited) promotes the entire waitlist.
     *
     * @return Collection<int, EventInvitation>
     */
    private function promoteIntoRoom(Event $event, ?int $room): Collection
    {
        $promoted = $event->invitations()
            ->where('status', EventInvitation::STATUS_WAITLISTED)
            ->orderBy('position')
            ->when($room !== null, fn ($query) => $query->limit($room))
            ->get();

        foreach ($promoted as $invitation) {
            $invitation->forceFill([
                'status' => EventInvitation::STATUS_GOING,
                'position' => null,
            ])->save();
        }

        $this->resequenceWaitlist($event);

        $promoted->load('user');

        foreach ($promoted as $invitation) {
            $this->postSystemMessage->post($event, "{$invitation->user->chatName()} is going.");
        }

        return $promoted;
    }

    /**
     * Renumber the waitlist contiguously, strictly in the order invitees
     * accepted onto it.
     */
    private function resequenceWaitlist(Event $event): void
    {
        $event->invitations()
            ->where('status', EventInvitation::STATUS_WAITLISTED)
            ->orderBy('responded_at')
            ->get()
            ->values()
            ->each(fn (EventInvitation $invitation, int $index) => $invitation->forceFill(['position' => $index + 1])->save());
    }
}
