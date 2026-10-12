<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Notifications\EventReminderNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Signature('events:send-reminders')]
#[Description('Send start-time reminders for events whose reminder window has arrived')]
class SendEventReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dueEvents = Event::query()
            ->whereNull('cancelled_at')
            ->whereNull('reminder_sent_at')
            ->where('ends_at', '>', now())
            ->get()
            ->filter(fn (Event $event) => $event->starts_at->subMinutes($event->reminder_offset)->isPast());

        foreach ($dueEvents as $event) {
            $this->sendReminder($event);
        }

        return self::SUCCESS;
    }

    /**
     * Claim the event's reminder atomically, then notify its confirmed
     * invitees. The claim is a bare UPDATE ... WHERE reminder_sent_at IS
     * NULL, which is atomic on every driver, so overlapping runs of this
     * command can't double-send.
     */
    private function sendReminder(Event $event): void
    {
        $claimed = Event::whereKey($event->id)
            ->whereNull('reminder_sent_at')
            ->update(['reminder_sent_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $recipients = $event->invitees()
            ->wherePivot('status', EventInvitation::STATUS_GOING)
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new EventReminderNotification($event));
        }
    }
}
