<?php

namespace App\Jobs;

use App\Actions\Events\PaintEventBackground;
use App\Models\Event;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Paints a new event's themed page backdrop after the response is sent,
 * so creating the event never waits on (or fails because of) image
 * generation. Until it's ready, or if it never is, the page falls back to
 * its cover photo.
 */
class GenerateEventBackground implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    public function __construct(public readonly int $eventId) {}

    public function handle(PaintEventBackground $paint): void
    {
        $event = Event::find($this->eventId);

        if ($event === null || $event->cancelled_at !== null || ! filled(config('services.gemini.key'))) {
            return;
        }

        try {
            $paint->paint($event);
        } catch (HttpException $exception) {
            Log::warning('Could not paint an event background.', [
                'event_id' => $event->id,
                'status' => $exception->getStatusCode(),
                'message' => $exception->getMessage(),
            ]);

            // Retry only problems that may pass (when it runs on a queue); a
            // missing key or an exhausted quota won't fix itself.
            if ($this->job !== null && in_array($exception->getStatusCode(), [502, 504], true)) {
                $this->release($this->backoff);
            }
        }
    }
}
