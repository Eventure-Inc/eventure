<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DemoEventsSeeder extends Seeder
{
    private const VOLLEYBALL_COVER_PATH = 'event-covers/volleyball-tournament.jpg';

    /**
     * Recreate the demo events and conversations built by hand on the team's
     * accounts, so they appear on every machine after seeding. Expects the
     * accounts and the Capstone event from DatabaseSeeder to exist.
     */
    public function run(): void
    {
        $omar = $this->user('omar');
        $drew = $this->user('drew');
        $ethan = $this->user('ethan');
        $grace = $this->user('grace');
        $jason = $this->user('jason');
        $tyler = $this->user('tyler');

        Storage::disk('public')->put(
            self::VOLLEYBALL_COVER_PATH,
            (string) file_get_contents(database_path('seeders/demo-covers/volleyball-tournament.jpg')),
        );

        $volleyball = Event::factory()->create([
            'host_id' => $omar->id,
            'name' => 'Volleyball Tournament',
            'description' => 'We are running a volleyball tournament! gather your team and come compete with others to win high prize',
            'location' => 'U OF M- Rec Center',
            'cover_image_path' => self::VOLLEYBALL_COVER_PATH,
            'starts_at' => '2026-11-25 15:00:00',
            'ends_at' => '2026-11-25 18:00:00',
            'capacity' => 36,
            'reminder_offset' => 1440,
        ]);

        EventInvitation::factory()->going()->create(['event_id' => $volleyball->id, 'user_id' => $drew->id]);

        foreach ([$ethan, $grace, $jason, $tyler] as $invitee) {
            EventInvitation::factory()->create(['event_id' => $volleyball->id, 'user_id' => $invitee->id]);
        }

        $this->userMessage($volleyball, $omar, 'i am very excited to playyy', '2026-11-04 00:06:49');
        $this->userMessage($volleyball, $omar, 'I will bring volleyballs as well', '2026-11-04 00:11:14');
        $this->userMessage($volleyball, $drew, 'how big is each team? need to know before i accept', '2026-11-04 00:16:17');
        $this->systemMessage($volleyball, 'Drew C. is going.', '2026-11-04 00:16:24');
        $this->systemMessage($volleyball, 'Drew C. is no longer going.', '2026-11-04 00:16:56');
        $this->userMessage($volleyball, $omar, '6 players per team', '2026-11-04 00:17:50');
        $this->userMessage($volleyball, $drew, 'ok bet', '2026-11-04 00:44:37');
        $this->systemMessage($volleyball, 'Drew C. is going.', '2026-11-04 00:44:39');

        $lunch = Event::factory()->create([
            'host_id' => $omar->id,
            'name' => 'Lunch Gathering',
            'description' => "Hey everyone! \nI have recently spoken to the management regarding a work lunch before our meeting on Monday. \n\nPlease join us for a quick bites before the 4 hours meeting!!",
            'location' => 'The vault Downtown - Fenton, MI',
            'cover_preset' => 'dinner',
            'starts_at' => '2026-11-30 17:00:00',
            'ends_at' => '2026-11-30 18:20:00',
            'capacity' => null,
            'reminder_offset' => 1440,
        ]);

        foreach ([$drew, $ethan, $grace, $jason, $tyler] as $invitee) {
            EventInvitation::factory()->create(['event_id' => $lunch->id, 'user_id' => $invitee->id]);
        }

        $capstone = Event::where('name', 'Capstone demo run-through')->firstOrFail();
        $this->userMessage($capstone, $omar, 'yo', '2026-11-04 00:12:53');
    }

    private function user(string $name): User
    {
        return User::where('email', "{$name}@eventure.website")->firstOrFail();
    }

    private function userMessage(Event $event, User $sender, string $body, string $sentAt): void
    {
        Message::factory()->create([
            'event_id' => $event->id,
            'user_id' => $sender->id,
            'body' => $body,
            'created_at' => $sentAt,
        ]);
    }

    private function systemMessage(Event $event, string $body, string $sentAt): void
    {
        Message::factory()->system()->create([
            'event_id' => $event->id,
            'body' => $body,
            'created_at' => $sentAt,
        ]);
    }
}
