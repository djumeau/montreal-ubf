<?php

namespace Tests\Feature;

use App\Enums\EventCategory;
use App\Enums\Role;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The 2026-12-08 migration moves timestamps saved while the app ran in UTC to Montreal time; event times stay as typed.
 */
class TimezoneMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_08_120000_convert_timestamps_to_montreal_time.php');
    }

    public function test_converts_utc_timestamps_to_montreal_time_and_leaves_event_times_alone(): void
    {
        $winter = DB::table('inquiries')->insertGetId([
            'name' => 'A', 'email' => 'a@example.com', 'message' => 'Hi',
            'created_at' => '2026-12-07 18:30:00', 'updated_at' => '2026-12-07 18:30:00', // UTC: 1:30 p.m. in Montreal (UTC-5)
        ]);
        $summer = DB::table('inquiries')->insertGetId([
            'name' => 'B', 'email' => 'b@example.com', 'message' => 'Hi',
            'created_at' => '2026-07-01 03:00:00', 'updated_at' => null, // UTC: 11 p.m. the day before in Montreal (UTC-4)
        ]);
        $event = Event::create([
            'title_en' => 'Sunday Worship Service',
            'category' => EventCategory::SUNDAY_SERVICE,
            'minimum_profile' => Role::GUEST,
            'start_date' => '2026-12-13 11:00:00', // Typed in Montreal time
        ]);

        $this->migration()->up();

        $this->assertSame('2026-12-07 13:30:00', DB::table('inquiries')->where('id', $winter)->value('created_at'));
        $this->assertSame('2026-06-30 23:00:00', DB::table('inquiries')->where('id', $summer)->value('created_at'));
        $this->assertNull(DB::table('inquiries')->where('id', $summer)->value('updated_at'));
        $this->assertSame('2026-12-13 11:00:00', DB::table('events')->where('id', $event->id)->value('start_date'));

        // down() undoes it
        $this->migration()->down();
        $this->assertSame('2026-12-07 18:30:00', DB::table('inquiries')->where('id', $winter)->value('created_at'));
    }

    public function test_the_app_runs_in_montreal_time(): void
    {
        $this->assertSame('America/Toronto', config('app.timezone'));
        $this->assertSame('America/Toronto', now()->timezoneName);
    }
}
