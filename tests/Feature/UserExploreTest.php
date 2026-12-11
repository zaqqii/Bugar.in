<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserExploreTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_explore_shows_only_upcoming_events_and_schedules_with_full_and_paid_states(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 10, 0, 0, 'Asia/Jakarta'));

        $owner = User::factory()->create(['role' => 'community_owner']);
        $user = User::factory()->create(['role' => 'user']);
        $otherUser = User::factory()->create(['role' => 'user']);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Explore Test',
            'slug' => 'komunitas-explore-test-' . Str::random(5),
            'sport_category' => 'badminton',
            'city' => 'Jakarta',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        // Past event & past schedule (must NOT appear)
        Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Event Lampau Kemarin',
            'slug' => 'event-lampau-' . Str::random(5),
            'type' => 'fun_match',
            'event_date' => '2026-12-09',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'location' => 'GOR Lama',
            'status' => 'published',
            'is_active' => true,
        ]);
        Schedule::create([
            'community_id' => $community->id,
            'title' => 'Jadwal Lampau Kemarin',
            'date' => '2026-12-09',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'location' => 'GOR Lama',
            'status' => 'upcoming',
            'is_active' => true,
        ]);

        // Upcoming full event
        $fullEvent = Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Turnamen Explore Penuh',
            'slug' => 'turnamen-explore-penuh-' . Str::random(5),
            'type' => 'tournament',
            'event_date' => '2026-12-18',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'location' => 'Senayan',
            'capacity' => 1,
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
        ]);
        Participant::create([
            'user_id' => $otherUser->id,
            'participatable_type' => Event::class,
            'participatable_id' => $fullEvent->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        // Upcoming paid event
        Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Fun Match Berbayar Explore',
            'slug' => 'fun-match-berbayar-' . Str::random(5),
            'type' => 'fun_match',
            'event_date' => '2026-12-19',
            'start_time' => '19:00:00',
            'end_time' => '21:00:00',
            'location' => 'GOR Kuningan',
            'capacity' => 16,
            'registration_fee' => 65000,
            'status' => 'published',
            'is_active' => true,
        ]);

        // Upcoming schedule
        Schedule::create([
            'community_id' => $community->id,
            'title' => 'Latihan Rutin Explore',
            'date' => '2026-12-17',
            'start_time' => '18:00:00',
            'end_time' => '20:00:00',
            'location' => 'GOR Depok',
            'capacity' => 12,
            'status' => 'upcoming',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->get(route('user.explore'));

        $response->assertOk();
        $response->assertDontSee('Event Lampau Kemarin');
        $response->assertDontSee('Jadwal Lampau Kemarin');
        $response->assertSee('Turnamen Explore Penuh');
        $response->assertSee('Fun Match Berbayar Explore');
        $response->assertSee('Latihan Rutin Explore');
        $response->assertSee('Berbayar · Rp 65.000');
        $response->assertSee('Penuh');
        $response->assertSee('Lihat Detail');
        $response->assertSee(route('user.communities.show', $community->id));
    }
}
