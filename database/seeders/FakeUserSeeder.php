<?php

namespace Database\Seeders;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FakeUserSeeder extends Seeder
{
    /**
     * Seed 200 fake, non-admin, verified users, each with a random number
     * (0-19) of connections to another fake user.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $users = User::factory()->count(200)->create();

            $existingPairs = [];

            foreach ($users as $user) {
                $target = random_int(0, 19);

                if ($target === 0) {
                    continue;
                }

                $made = 0;

                foreach ($users->where('id', '!=', $user->id)->shuffle() as $other) {
                    if ($made >= $target) {
                        break;
                    }

                    [$a, $b] = Connection::pairIds($user->id, $other->id);
                    $key = "{$a}:{$b}";

                    if (isset($existingPairs[$key])) {
                        continue;
                    }

                    $existingPairs[$key] = true;
                    $accepted = fake()->boolean(85);

                    Connection::create([
                        'user_1_id' => $a,
                        'user_2_id' => $b,
                        'requested_by' => $user->id,
                        'status' => $accepted ? Connection::STATUS_ACCEPTED : Connection::STATUS_PENDING,
                        'responded_at' => $accepted ? now() : null,
                    ]);

                    $made++;
                }
            }
        });
    }
}
