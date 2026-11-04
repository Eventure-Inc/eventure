<?php

namespace Database\Seeders;

use App\Models\Connection;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $omar = User::factory()->create([
            'first_name' => 'Omar',
            'last_name' => 'Alhallak',
            'email' => 'omar@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('bird.present.quiet.13'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        $drew = User::factory()->create([
            'first_name' => 'Drew',
            'last_name' => 'Conner',
            'email' => 'drew@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('bird.present.quiet.13'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        $ethan = User::factory()->create([
            'first_name' => 'Ethan',
            'last_name' => 'Hunt',
            'email' => 'ethan@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('bird.present.quiet.13'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        $tyler = User::factory()->create([
            'first_name' => 'Tyler',
            'last_name' => 'Judd',
            'email' => 'tyler@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('bird.present.quiet.13'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        $grace = User::factory()->create([
            'first_name' => 'Grace',
            'last_name' => 'LaBelle',
            'email' => 'grace@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('bird.present.quiet.13'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        $jason = User::factory()->create([
            'first_name' => 'Jason',
            'last_name' => 'Rogers',
            'email' => 'jason@eventure.website',
            'email_verified_at' => now(),
            'password' => Hash::make('bird.present.quiet.13'),
            'timezone' => 'America/Detroit',
            'is_admin' => true,
        ]);

        $team = [$omar, $drew, $ethan, $tyler, $grace, $jason];

        foreach ($team as $index => $user) {
            foreach (array_slice($team, $index + 1) as $other) {
                $isPending = $user->is($grace) && $other->is($jason);

                Connection::create([
                    'user_1_id' => $user->id,
                    'user_2_id' => $other->id,
                    'requested_by' => $user->id,
                    'status' => $isPending ? Connection::STATUS_PENDING : Connection::STATUS_ACCEPTED,
                    'responded_at' => $isPending ? null : now(),
                ]);
            }
        }

        $gameNight = Event::factory()->create([
            'host_id' => $tyler->id,
            'name' => 'Friday board game night',
            'location' => "Tyler's place",
        ]);
        EventInvitation::factory()->going()->create(['event_id' => $gameNight->id, 'user_id' => $omar->id]);
        EventInvitation::factory()->going()->create(['event_id' => $gameNight->id, 'user_id' => $grace->id]);
        EventInvitation::factory()->declined()->create(['event_id' => $gameNight->id, 'user_id' => $drew->id]);
        EventInvitation::factory()->create(['event_id' => $gameNight->id, 'user_id' => $ethan->id]);

        $demoRun = Event::factory()->withCapacity(2)->create([
            'host_id' => $omar->id,
            'name' => 'Capstone demo run-through',
            'location' => 'Murchie Science 340',
        ]);
        EventInvitation::factory()->going()->create(['event_id' => $demoRun->id, 'user_id' => $drew->id]);
        EventInvitation::factory()->going()->create(['event_id' => $demoRun->id, 'user_id' => $ethan->id]);
        EventInvitation::factory()->waitlisted(1)->create(['event_id' => $demoRun->id, 'user_id' => $tyler->id]);
        EventInvitation::factory()->waitlisted(2)->create(['event_id' => $demoRun->id, 'user_id' => $jason->id]);
        EventInvitation::factory()->create(['event_id' => $demoRun->id, 'user_id' => $grace->id]);

        $kickoff = Event::factory()->past()->create([
            'host_id' => $grace->id,
            'name' => 'Team kickoff',
        ]);
        EventInvitation::factory()->going()->create(['event_id' => $kickoff->id, 'user_id' => $tyler->id]);
        EventInvitation::factory()->going()->create(['event_id' => $kickoff->id, 'user_id' => $omar->id]);

        Message::factory()->create(['event_id' => $gameNight->id, 'user_id' => $tyler->id, 'body' => 'Bring snacks if you can!']);
        Message::factory()->create(['event_id' => $gameNight->id, 'user_id' => $omar->id, 'body' => "I'll bring Catan."]);
        Message::factory()->system()->create(['event_id' => $gameNight->id, 'body' => 'Grace is going.']);

        $this->call(DemoEventsSeeder::class);
        $this->call(FakeUserSeeder::class);
    }
}
