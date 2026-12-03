<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PointsHistory;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LevelPriorityAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createUser(array $attributes = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'User ' . uniqid(),
            'email' => 'user_' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'role' => 'user',
            'total_points' => 0,
            'is_active' => true,
        ], $attributes));
        $user->save();

        return $user;
    }

    private function createCommunity(User $owner, array $attributes = []): Community
    {
        $community = new Community();
        $community->forceFill(array_merge([
            'owner_id' => $owner->id,
            'name' => 'Komunitas ' . uniqid(),
            'slug' => 'komunitas-' . uniqid(),
            'sport_category' => 'running',
            'verification_status' => 'verified',
            'is_active' => true,
            'is_public' => true,
            'followers_count' => 0,
            'members_count' => 0,
            'average_rating' => 0.00,
            'ratings_count' => 0,
        ], $attributes));
        $community->save();

        return $community;
    }

    private function createEvent(Community $community, array $attributes = []): Event
    {
        $event = new Event();
        $event->forceFill(array_merge([
            'community_id' => $community->id,
            'title' => 'Event ' . uniqid(),
            'slug' => 'event-' . uniqid(),
            'type' => 'gathering',
            'sport_category' => $community->sport_category,
            'location' => 'Stadion Utama',
            'event_date' => '2026-12-10',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'timezone' => 'WIB',
            'capacity' => 50,
            'registration_fee' => 0,
            'status' => 'published',
            'is_active' => true,
            'participants_count' => 0,
            'points_reward' => 0,
        ], $attributes));
        $event->save();

        return $event;
    }

    private function createSchedule(Community $community, array $attributes = []): Schedule
    {
        $schedule = new Schedule();
        $schedule->forceFill(array_merge([
            'community_id' => $community->id,
            'title' => 'Jadwal ' . uniqid(),
            'date' => '2026-12-01',
            'day_of_week' => 'tuesday',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'capacity' => 30,
            'status' => 'open',
            'is_recurring' => false,
            'is_active' => true,
            'streak_enabled' => true,
        ], $attributes));
        $schedule->save();

        return $schedule;
    }

    public function test_event_participants_prioritize_level_5_at_the_top_for_provider(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        $userLevel5 = $this->createUser([
            'name' => 'Andi AllRounder',
            'email' => 'andi.level5.rahasia@example.com',
            'total_points' => 2500, // Level 5
        ]);
        $userLevel3 = $this->createUser([
            'name' => 'Budi Konsisten',
            'total_points' => 650, // Level 3
        ]);
        $userLevel1 = $this->createUser([
            'name' => 'Citra Pemula',
            'total_points' => 50, // Level 1
        ]);

        // Level 5 mendaftar paling awal, namun tetap harus tampil paling atas sendiri
        $p5 = new Participant();
        $p5->forceFill([
            'user_id' => $userLevel5->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => Carbon::now()->subHours(5),
        ])->save();

        $p3 = new Participant();
        $p3->forceFill([
            'user_id' => $userLevel3->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => Carbon::now()->subHour(),
        ])->save();

        $p1 = new Participant();
        $p1->forceFill([
            'user_id' => $userLevel1->id,
            'participatable_type' => Event::class,
            'participatable_id' => $event->id,
            'status' => 'registered',
            'registered_at' => Carbon::now(),
        ])->save();

        $response = $this->actingAs($owner)->get(route('penyedia-komunitas.events.show', $event));
        $response->assertStatus(200);

        $participants = $response->viewData('participants');
        $orderedUserIds = $participants->pluck('user_id')->values()->all();

        $this->assertEquals([$userLevel5->id, $userLevel1->id, $userLevel3->id], $orderedUserIds);
        $response->assertSee('Prioritas');
        $response->assertSee('Level 5 (All-Rounder)');
        $response->assertSee('Level 3 · Konsisten');
        $response->assertSee('Level 1 · Pemula');
        $response->assertDontSee('andi.level5.rahasia@example.com');
    }

    public function test_user_dashboard_hides_reward_mitra_and_limits_histories_to_7_with_see_all_links(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $user = $this->createUser(['total_points' => 450]);

        for ($i = 1; $i <= 9; $i++) {
            $schedule = $this->createSchedule($community, [
                'title' => "Sesi Aktivitas Ke-{$i}",
                'date' => Carbon::now()->subDays(10 - $i)->toDateString(),
            ]);

            $participant = new Participant();
            $participant->forceFill([
                'user_id' => $user->id,
                'participatable_type' => Schedule::class,
                'participatable_id' => $schedule->id,
                'status' => 'attended',
                'registered_at' => Carbon::now()->subDays(10 - $i),
            ])->save();

            $attendance = new Attendance();
            $attendance->forceFill([
                'participant_id' => $participant->id,
                'marked_by' => $owner->id,
                'method' => 'qr_scan',
                'check_in_at' => Carbon::now()->subDays(10 - $i)->setTime(8, 15),
            ])->save();

            $history = new PointsHistory();
            $history->forceFill([
                'user_id' => $user->id,
                'points' => 30,
                'balance_after' => $i * 30,
                'source' => 'attendance',
                'pointable_type' => Schedule::class,
                'pointable_id' => $schedule->id,
                'dedupe_key' => 'test-hist-' . $i . '-' . uniqid(),
                'description' => "Poin Transaksi Ke-{$i}",
                'created_at' => Carbon::now()->subDays(10 - $i),
                'updated_at' => Carbon::now()->subDays(10 - $i),
            ])->save();
        }

        $response = $this->actingAs($user)->get(route('user.dashboard', ['section' => 'streak']));
        $response->assertStatus(200);

        // Reward Mitra Olahraga & dua kartu statistik yang dihapus tidak boleh tampil
        $response->assertDontSee('Reward Mitra Olahraga');
        $response->assertDontSee('Minggu berturut-turut dengan kehadiran valid');
        $response->assertDontSee('Kehadiran dari komunitas yang memenuhi syarat');

        // Showcase api streak + 2 kartu tersisa tampil tanpa emoji
        $response->assertSee('streakFlameGrad');
        $response->assertSee('weeks');
        $response->assertSee('Gerak Poin');
        $response->assertSee('Rekor Streak');

        // Link Lihat Seluruhnya tampil untuk kedua riwayat
        $response->assertSee(route('user.history.activities'));
        $response->assertSee(route('user.history.points'));
        $response->assertSee('Lihat Seluruhnya');

        // Points history dari controller dibatasi 7
        $this->assertCount(7, $response->viewData('pointsHistory'));

        // Terbaru 7 tampil, 2 terlama tidak tampil pada kartu ringkasan poin
        $response->assertSee('Poin Transaksi Ke-9');
        $response->assertSee('Poin Transaksi Ke-3');
        $response->assertDontSee('Poin Transaksi Ke-2');
        $response->assertDontSee('Poin Transaksi Ke-1');
    }

    public function test_paginated_verified_activities_and_points_history_pages_work(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $user = $this->createUser(['total_points' => 390]);

        for ($i = 1; $i <= 13; $i++) {
            $num = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $schedule = $this->createSchedule($community, [
                'title' => "Sesi Paginasi Ke-{$num}",
                'date' => Carbon::now()->subDays(14 - $i)->toDateString(),
            ]);

            $participant = new Participant();
            $participant->forceFill([
                'user_id' => $user->id,
                'participatable_type' => Schedule::class,
                'participatable_id' => $schedule->id,
                'status' => 'attended',
                'registered_at' => Carbon::now()->subDays(14 - $i),
            ])->save();

            $attendance = new Attendance();
            $attendance->forceFill([
                'participant_id' => $participant->id,
                'marked_by' => $owner->id,
                'method' => 'manual',
                'check_in_at' => Carbon::now()->subDays(14 - $i)->setTime(9, 0),
            ])->save();

            $history = new PointsHistory();
            $history->forceFill([
                'user_id' => $user->id,
                'points' => 30,
                'balance_after' => $i * 30,
                'source' => 'attendance',
                'pointable_type' => Schedule::class,
                'pointable_id' => $schedule->id,
                'dedupe_key' => 'test-page-' . $i . '-' . uniqid(),
                'description' => "Riwayat Poin Paginasi Ke-{$num}",
                'created_at' => Carbon::now()->subDays(14 - $i),
                'updated_at' => Carbon::now()->subDays(14 - $i),
            ])->save();
        }

        // Halaman 1 Aktivitas (10 item) & Halaman 2 (3 item)
        $actPage1 = $this->actingAs($user)->get(route('user.history.activities'));
        $actPage1->assertStatus(200);
        $this->assertCount(10, $actPage1->viewData('activities'));
        $this->assertEquals(13, $actPage1->viewData('activities')->total());
        $actPage1->assertSee('Sesi Paginasi Ke-13');
        $actPage1->assertDontSee('Sesi Paginasi Ke-01');

        $actPage2 = $this->actingAs($user)->get(route('user.history.activities', ['page' => 2]));
        $actPage2->assertStatus(200);
        $this->assertCount(3, $actPage2->viewData('activities'));
        $actPage2->assertSee('Sesi Paginasi Ke-01');

        // Halaman 1 Poin (10 item) & Halaman 2 (3 item)
        $ptsPage1 = $this->actingAs($user)->get(route('user.history.points'));
        $ptsPage1->assertStatus(200);
        $this->assertCount(10, $ptsPage1->viewData('pointsHistories'));
        $this->assertEquals(13, $ptsPage1->viewData('pointsHistories')->total());
        $ptsPage1->assertSee('Riwayat Poin Paginasi Ke-13');
        $ptsPage1->assertDontSee('Riwayat Poin Paginasi Ke-01');

        $ptsPage2 = $this->actingAs($user)->get(route('user.history.points', ['page' => 2]));
        $ptsPage2->assertStatus(200);
        $this->assertCount(3, $ptsPage2->viewData('pointsHistories'));
        $ptsPage2->assertSee('Riwayat Poin Paginasi Ke-01');
    }

    public function test_landing_page_removes_reward_sections(): void
    {
        $response = $this->get(route('landing'));

        $response->assertStatus(200);
        $response->assertDontSee('Gamifikasi & Reward');
        $response->assertDontSee('Buka Reward Store');
        $response->assertDontSee('voucher apresiasi');
        $response->assertDontSee('Gold Member');
    }
}
