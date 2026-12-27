<?php

namespace App\Domains\Calendar\Database\Seeders;

use App\Domains\Auth\Database\Seeders\E2eAccountsSeeder;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\ChapterHeldNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlanningChangedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WithoutWriterNotification;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Notification\Public\Api\NotificationPublicApi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Notifications of the collaborative-writing activity for the browser spec, mirrored in
 * `e2e/support/fixtures.ts`: `confirmed` has one N1 with four lines, `admin` (creator of every
 * activity) has an N5 per reason and two N6. A separate seeder: it needs the profiles, and the
 * activity seeder's own test asserts that seeding sends nothing.
 */
class E2eCollaborativeStoryNotificationsSeeder extends Seeder
{
    public function run(): void
    {
        $turn = Activity::where('slug', E2eCollaborativeStorySeeder::TURN_SLUG)->first();
        $ids = DB::table('users')->whereIn('email', [E2eAccountsSeeder::ADMIN_EMAIL, E2eAccountsSeeder::CONFIRMED_EMAIL])
            ->pluck('id', 'email');
        if ($turn === null || $ids->count() < 2) {
            return;
        }
        $admin = (int) $ids[E2eAccountsSeeder::ADMIN_EMAIL];
        $confirmed = (int) $ids[E2eAccountsSeeder::CONFIRMED_EMAIL];

        $notifications = app(NotificationPublicApi::class);
        $notifications->createNotification([$confirmed], new PlanningChangedNotification($turn->name, $turn->slug, [
            ['kind' => 'added', 'number' => 1],
            ['kind' => 'dates', 'number' => 2],
            ['kind' => 'removed', 'number' => 3],
            ['kind' => 'withdrawn', 'number' => 4],
        ]));

        foreach (ChapterHeldNotification::REASONS as $i => $reason) {
            $notifications->createNotification([$admin], new ChapterHeldNotification($turn->name, $turn->id, $i + 1, $reason));
        }
        $notifications->createNotification([$admin], new WithoutWriterNotification($turn->name, $turn->id, [3]));
        $notifications->createNotification([$admin], new WithoutWriterNotification($turn->name, $turn->id, [2, 3, 4]));
    }
}
