<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Event;
use App\Services\VenueClashes;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\HistorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class SampleDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sample_schedule_has_a_past_and_no_overlaps(): void
    {
        Storage::fake();
        $this->seed(DatabaseSeeder::class);

        $events = Event::all();
        $this->assertGreaterThan(200, $events->count());
        $this->assertTrue($events->min('event_date')->lt(today()->subMonths(16)));
        $this->assertSame([], VenueClashes::within($events), 'no two events share a venue at the same time');
        $this->assertSame(0, $events->whereNull('venue_id')->count(), 'every venue is on the list');

        $answered = Booking::whereNotNull('answered_at')->with('event')->get();
        $this->assertGreaterThan(10, $answered->where('status', 'approved')->count());
        $this->assertGreaterThan(0, $answered->where('status', 'declined')->count());
        foreach ($answered as $booking) {
            $this->assertTrue($booking->answered_at->gt($booking->created_at) && $booking->answered_at->lt($booking->event_date));
            $this->assertSame($booking->status === 'approved' ? $booking->name : null, $booking->event?->name);
        }

        // It's only added once.
        $this->expectException(RuntimeException::class);
        $this->seed(HistorySeeder::class);
    }

    public function test_it_is_never_added_to_a_real_schedule(): void
    {
        Event::factory()->create();

        try {
            $this->seed(HistorySeeder::class);
            $this->fail('It was added.');
        } catch (RuntimeException) {
            $this->assertSame(1, Event::count());
        }
    }
}
