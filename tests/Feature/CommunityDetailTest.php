<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\CommunityMember;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommunityDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_community_detail_computes_created_and_executed_events_and_schedules(): void
    {
        $owner = User::factory()->create(['role' => 'community_owner']);
        $viewer = User::factory()->create(['role' => 'user']);
        $attendee = User::factory()->create(['role' => 'user']);
        $registrant = User::factory()->create(['role' => 'user']);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Jakarta Trail Club',
            'slug' => 'jakarta-trail-club-' . Str::random(5),
            'sport_category' => 'running',
            'description' => 'Komunitas lari lintas alam.',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        // 2 events: 1 attended, 1 registered only
        $attendedEvent = Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Trail Event 1',
            'slug' => 'trail-event-1-' . Str::random(5),
            'type' => 'fun_run',
            'event_date' => now()->subDays(2)->toDateString(),
            'start_time' => '06:00:00',
            'end_time' => '09:00:00',
            'location' => 'Sentul',
            'status' => 'completed',
            'is_active' => true,
        ]);
        $registeredOnlyEvent = Event::create([
            'community_id' => $community->id,
            'created_by' => $owner->id,
            'title' => 'Trail Event 2',
            'slug' => 'trail-event-2-' . Str::random(5),
            'type' => 'fun_run',
            'event_date' => now()->addDays(5)->toDateString(),
            'start_time' => '06:00:00',
            'end_time' => '09:00:00',
            'location' => 'GBK',
            'status' => 'published',
            'is_active' => true,
        ]);

        Participant::create([
            'user_id' => $attendee->id,
            'participatable_type' => Event::class,
            'participatable_id' => $attendedEvent->id,
            'status' => 'attended',
            'registered_at' => now()->subDays(3),
        ]);
        Participant::create([
            'user_id' => $registrant->id,
            'participatable_type' => Event::class,
            'participatable_id' => $registeredOnlyEvent->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        // 3 schedules: 1 attended, 1 registered only, 1 empty
        $attendedSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Latihan Pagi',
            'date' => now()->subDay()->toDateString(),
            'start_time' => '06:00:00',
            'end_time' => '07:30:00',
            'location' => 'GBK',
            'status' => 'completed',
            'is_active' => true,
        ]);
        $registeredSchedule = Schedule::create([
            'community_id' => $community->id,
            'title' => 'Latihan Sore',
            'date' => now()->addDays(2)->toDateString(),
            'start_time' => '17:00:00',
            'end_time' => '18:30:00',
            'location' => 'Senayan',
            'status' => 'upcoming',
            'is_active' => true,
        ]);
        Schedule::create([
            'community_id' => $community->id,
            'title' => 'Latihan Minggu',
            'date' => now()->addDays(4)->toDateString(),
            'start_time' => '07:00:00',
            'end_time' => '08:30:00',
            'location' => 'Monas',
            'status' => 'upcoming',
            'is_active' => true,
        ]);

        Participant::create([
            'user_id' => $attendee->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $attendedSchedule->id,
            'status' => 'attended',
            'registered_at' => now()->subDays(2),
        ]);
        Participant::create([
            'user_id' => $registrant->id,
            'participatable_type' => Schedule::class,
            'participatable_id' => $registeredSchedule->id,
            'status' => 'registered',
            'registered_at' => now(),
        ]);

        // Add 1 active, 1 left, and 1 banned member (only active should count)
        CommunityMember::create([
            'user_id' => $attendee->id,
            'community_id' => $community->id,
            'status' => 'active',
            'joined_at' => now()->subDays(5),
        ]);
        CommunityMember::create([
            'user_id' => $registrant->id,
            'community_id' => $community->id,
            'status' => 'left',
            'joined_at' => now()->subDays(4),
            'left_at' => now()->subDay(),
        ]);
        CommunityMember::create([
            'user_id' => User::factory()->create(['role' => 'user'])->id,
            'community_id' => $community->id,
            'status' => 'banned',
            'joined_at' => now()->subDays(4),
        ]);

        $response = $this->actingAs($viewer)->get(route('user.communities.show', $community->id));

        $response->assertOk();
        $loaded = $response->viewData('community');
        $this->assertSame(1, (int) $loaded->members_count);
        $this->assertCount(1, $loaded->members);
        $this->assertSame(2, (int) $loaded->events_created_count);
        $this->assertSame(1, (int) $loaded->events_executed_count);
        $this->assertSame(3, (int) $loaded->schedules_created_count);
        $this->assertSame(1, (int) $loaded->schedules_executed_count);

        $response->assertSee('Event Dibuat');
        $response->assertSee('Event Dilaksanakan');
        $response->assertSee('Jadwal Dibuat');
        $response->assertSee('Jadwal Dilaksanakan');
        $response->assertSee('Terverifikasi');
        $response->assertSee('Bergabung sejak');
        $response->assertDontSee('Event Selesai');
        $response->assertDontSee('Rating');
    }

    public function test_community_without_banner_or_logo_and_unverified_renders_cleanly(): void
    {
        $owner = User::factory()->create(['role' => 'community_owner']);
        $viewer = User::factory()->create(['role' => 'user']);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Tanpa Media',
            'slug' => 'komunitas-tanpa-media-' . Str::random(5),
            'sport_category' => 'running',
            'cover_image' => null,
            'logo' => null,
            'verification_status' => 'pending',
            'is_active' => true,
            'is_public' => true,
        ]);

        $response = $this->actingAs($viewer)->get(route('user.communities.show', $community->id));

        $response->assertOk();
        $response->assertSee('Belum Terverifikasi');
        $response->assertSee('from-violet-900');
        $response->assertSee('Gabung Komunitas');
    }

    public function test_blocked_user_and_inactive_community_see_disabled_join_button(): void
    {
        $owner = User::factory()->create(['role' => 'community_owner']);
        $blockedUser = User::factory()->create(['role' => 'user']);
        $normalUser = User::factory()->create(['role' => 'user']);

        $activeCommunity = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Blokir',
            'slug' => 'komunitas-blokir-' . Str::random(5),
            'sport_category' => 'futsal',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        CommunityBlock::create([
            'community_id' => $activeCommunity->id,
            'user_id' => $blockedUser->id,
            'blocked_by' => $owner->id,
            'reason' => 'No-show berulang',
        ]);

        $blockedRes = $this->actingAs($blockedUser)->get(route('user.communities.show', $activeCommunity->id));
        $blockedRes->assertOk();
        $blockedRes->assertSee('Bergabung Dibatasi');
        $blockedRes->assertDontSee('Gabung Komunitas');

        $inactiveCommunity = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Komunitas Nonaktif Test',
            'slug' => 'komunitas-nonaktif-test-' . Str::random(5),
            'sport_category' => 'badminton',
            'verification_status' => 'verified',
            'is_active' => false,
            'is_public' => true,
        ]);

        $inactiveRes = $this->actingAs($normalUser)->get(route('user.communities.show', $inactiveCommunity->id));
        $inactiveRes->assertOk();
        $inactiveRes->assertSee('Komunitas Nonaktif');
        $inactiveRes->assertDontSee('Gabung Komunitas');
    }

    public function test_follow_and_join_community_states_are_independent_and_persisted(): void
    {
        $owner = User::factory()->create(['role' => 'community_owner']);
        $user = User::factory()->create(['role' => 'user']);

        $community = Community::create([
            'owner_id' => $owner->id,
            'name' => 'Bandung Cycling Club',
            'slug' => 'bandung-cycling-club-' . Str::random(5),
            'sport_category' => 'cycling',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
        ]);

        // 1. Belum mengikuti dan belum menjadi anggota
        $initial = $this->actingAs($user)->get(route('user.communities.show', $community->id));
        $initial->assertOk();
        $initial->assertSee('Gabung Komunitas');
        $initial->assertSee('Ikuti pembaruan komunitas tanpa langsung menjadi anggota');
        $initial->assertDontSee('Berhenti mengikuti pembaruan komunitas');
        $this->assertFalse((bool) $initial->viewData('isFollower'));
        $this->assertFalse((bool) $initial->viewData('isMember'));
        $this->assertSame(0, (int) $initial->viewData('community')->followers_count);
        $this->assertSame(0, (int) $initial->viewData('community')->members_count);

        // 2. Mengikuti komunitas -> followers_count bertambah, tetapi tidak menjadi anggota
        $this->actingAs($user)
            ->post(route('user.communities.follow', $community->id))
            ->assertRedirect();

        $afterFollow = $this->actingAs($user)->get(route('user.communities.show', $community->id));
        $afterFollow->assertOk();
        $afterFollow->assertSee('Berhenti mengikuti pembaruan komunitas');
        $afterFollow->assertSee('Mengikuti');
        $afterFollow->assertSee('Gabung Komunitas');
        $this->assertTrue((bool) $afterFollow->viewData('isFollower'));
        $this->assertFalse((bool) $afterFollow->viewData('isMember'));
        $this->assertSame(1, (int) $afterFollow->viewData('community')->followers_count);
        $this->assertSame(0, (int) $afterFollow->viewData('community')->members_count);

        // 3. Bergabung komunitas -> menjadi anggota aktif, status follow tetap terjaga
        $this->actingAs($user)
            ->post(route('user.communities.join', $community->id))
            ->assertRedirect();

        $afterJoin = $this->actingAs($user)->get(route('user.communities.show', $community->id));
        $afterJoin->assertOk();
        $afterJoin->assertSee('Anggota Aktif');
        $afterJoin->assertSee('Berhenti mengikuti pembaruan komunitas');
        $afterJoin->assertDontSee('Gabung Komunitas');
        $this->assertTrue((bool) $afterJoin->viewData('isMember'));
        $this->assertTrue((bool) $afterJoin->viewData('isFollower'));
        $this->assertSame(1, (int) $afterJoin->viewData('community')->members_count);
        $this->assertSame(1, (int) $afterJoin->viewData('community')->followers_count);

        // 4. Berhenti mengikuti komunitas -> followers_count turun, status anggota tetap aktif
        $this->actingAs($user)
            ->delete(route('user.communities.unfollow', $community->id))
            ->assertRedirect();

        // 5. Buka kembali detail komunitas setelah status berubah
        $reopened = $this->actingAs($user)->get(route('user.communities.show', $community->id));
        $reopened->assertOk();
        $reopened->assertSee('Anggota Aktif');
        $reopened->assertSee('Ikuti pembaruan komunitas tanpa langsung menjadi anggota');
        $reopened->assertDontSee('Berhenti mengikuti pembaruan komunitas');
        $reopened->assertDontSee('Gabung Komunitas');
        $this->assertTrue((bool) $reopened->viewData('isMember'));
        $this->assertFalse((bool) $reopened->viewData('isFollower'));
        $this->assertSame(1, (int) $reopened->viewData('community')->members_count);
        $this->assertSame(0, (int) $reopened->viewData('community')->followers_count);
    }
}
