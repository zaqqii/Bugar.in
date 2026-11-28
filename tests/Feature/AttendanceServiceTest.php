<?php

/**
 * Catatan Pengujian SQLite:
 * Database sqlite dalam memori (:memory:) tidak menguji kunci baris (lockForUpdate)
 * maupun balapan antar-proses (race conditions). Urutan lock baku (User -> Kegiatan -> Participant)
 * dan perilaku dua klik bersamaan tetap diuji manual di database PostgreSQL (Neon).
 */

namespace Tests\Feature;

use App\Exceptions\CheckinException;
use App\Models\Attendance;
use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PointsHistory;
use App\Models\Schedule;
use App\Models\Streak;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceServiceTest extends TestCase
{
    use RefreshDatabase;

    protected AttendanceService $attendanceService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->attendanceService = app(AttendanceService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); // Reset Carbon mock time
        parent::tearDown();
    }

    // =========================================================================
    // Helper Pembuatan Data Uji (Model::forceFill + save untuk bypass $fillable)
    // =========================================================================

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
            'event_date' => '2026-12-01',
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

    private function createParticipant(User $user, $participatable, array $attributes = []): Participant
    {
        $participant = new Participant();
        $participant->forceFill(array_merge([
            'user_id' => $user->id,
            'participatable_type' => get_class($participatable),
            'participatable_id' => $participatable->id,
            'status' => 'registered',
            'registered_at' => now(),
        ], $attributes));
        $participant->save();

        return $participant;
    }

    // =========================================================================
    // TES EVENT (1 - 17)
    // =========================================================================

    /**
     * 1. registered menjadi attended: baris attendances dibuat (method manual, marked_by = pemilik), participants.status attended.
     */
    public function test_event_registered_participant_becomes_attended_and_creates_attendance_record(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00'); // Di dalam jendela check-in WIB

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['verification_status' => 'verified']);
        $event = $this->createEvent($community);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $event, ['status' => 'registered']);

        $result = $this->attendanceService->checkIn($participant, $owner, 'manual');

        $this->assertEquals('attended', $participant->fresh()->status);
        $this->assertDatabaseHas('attendances', [
            'participant_id' => $participant->id,
            'marked_by' => $owner->id,
            'method' => 'manual',
        ]);
        $this->assertEquals('manual', $result['method']);
        $this->assertEquals($user->id, $result['user']->id);
    }

    /**
     * 2. Poin: komunitas verified memberi config points.event_attendance_verified,
     *    belum verified memberi event_attendance_unverified; sekali saja.
     *    Check-in kedua melempar CheckinException already_checked_in dan SUM(points_histories.points)
     *    serta users.total_points tidak bertambah.
     */
    public function test_event_attendance_awards_points_based_on_community_verification_once(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $expectedVerified = (int) config('points.event_attendance_verified', 10);
        $expectedUnverified = (int) config('points.event_attendance_unverified', 5);

        // Kasus A: Komunitas verified
        $ownerA = $this->createUser(['role' => 'community_owner']);
        $communityA = $this->createCommunity($ownerA, ['verification_status' => 'verified']);
        $eventA = $this->createEvent($communityA);
        $userA = $this->createUser();
        $participantA = $this->createParticipant($userA, $eventA);

        $this->attendanceService->checkIn($participantA, $ownerA, 'manual');
        $userA->refresh();
        $this->assertEquals($expectedVerified, $userA->total_points);
        $this->assertEquals($expectedVerified, (int) PointsHistory::where('user_id', $userA->id)->sum('points'));

        // Check-in kedua pada peserta yang sama harus melempar already_checked_in
        try {
            $this->attendanceService->checkIn($participantA, $ownerA, 'manual');
            $this->fail('Harusnya melempar CheckinException already_checked_in');
        } catch (CheckinException $e) {
            $this->assertEquals('already_checked_in', $e->getErrorCode());
        }

        // Poin tidak bertambah pada check-in kedua
        $userA->refresh();
        $this->assertEquals($expectedVerified, $userA->total_points);
        $this->assertEquals($expectedVerified, (int) PointsHistory::where('user_id', $userA->id)->sum('points'));

        // Kasus B: Komunitas belum verified
        $ownerB = $this->createUser(['role' => 'community_owner']);
        $communityB = $this->createCommunity($ownerB, ['verification_status' => 'pending']);
        $eventB = $this->createEvent($communityB);
        $userB = $this->createUser();
        $participantB = $this->createParticipant($userB, $eventB);

        $this->attendanceService->checkIn($participantB, $ownerB, 'manual');
        $userB->refresh();
        $this->assertEquals($expectedUnverified, $userB->total_points);
        $this->assertEquals($expectedUnverified, (int) PointsHistory::where('user_id', $userB->id)->sum('points'));
    }

    /**
     * 3. Poin event tidak tergantung streak_enabled (event tidak punya kolom itu).
     */
    public function test_event_points_awarded_independent_of_streak_enabled(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $this->assertFalse(
            Schema::hasColumn('events', 'streak_enabled'),
            'Tabel events terbukti tidak memiliki kolom streak_enabled.'
        );

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['verification_status' => 'verified']);
        $event = $this->createEvent($community);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $event);

        $this->attendanceService->checkIn($participant, $owner, 'manual');

        $user->refresh();
        $this->assertEquals((int) config('points.event_attendance_verified', 10), $user->total_points);
    }

    /**
     * 4. Streak: komunitas verified menghasilkan baris streaks baru untuk user;
     *    komunitas belum verified tidak membuat atau mengubah baris streaks.
     */
    public function test_event_streak_recorded_only_for_verified_community(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        // Kasus A: verified -> streak dibuat
        $ownerA = $this->createUser(['role' => 'community_owner']);
        $communityA = $this->createCommunity($ownerA, ['verification_status' => 'verified', 'sport_category' => 'running']);
        $eventA = $this->createEvent($communityA, ['sport_category' => 'running']);
        $userA = $this->createUser();
        $participantA = $this->createParticipant($userA, $eventA);

        $this->attendanceService->checkIn($participantA, $ownerA, 'manual');
        $this->assertDatabaseHas('streaks', [
            'user_id' => $userA->id,
            'sport_category' => 'running',
            'current_streak' => 1,
        ]);

        // Kasus B: unverified -> streak TIDAK dibuat
        $ownerB = $this->createUser(['role' => 'community_owner']);
        $communityB = $this->createCommunity($ownerB, ['verification_status' => 'pending', 'sport_category' => 'basket']);
        $eventB = $this->createEvent($communityB, ['sport_category' => 'basket']);
        $userB = $this->createUser();
        $participantB = $this->createParticipant($userB, $eventB);

        $this->attendanceService->checkIn($participantB, $ownerB, 'manual');
        $this->assertDatabaseMissing('streaks', [
            'user_id' => $userB->id,
        ]);
    }

    /**
     * 5. waiting_payment, waiting_list, dan cancelled ditolak not_registered;
     *    tidak ada baris attendance dan tidak ada poin.
     */
    public function test_event_ineligible_statuses_rejected_with_not_registered(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);

        $statuses = ['waiting_payment', 'waiting_list', 'cancelled'];

        foreach ($statuses as $status) {
            $user = $this->createUser();
            $participant = $this->createParticipant($user, $event, ['status' => $status]);

            try {
                $this->attendanceService->checkIn($participant, $owner, 'manual');
                $this->fail("Status {$status} seharusnya ditolak dengan CheckinException not_registered.");
            } catch (CheckinException $e) {
                $this->assertEquals('not_registered', $e->getErrorCode());
            }

            $this->assertDatabaseMissing('attendances', ['participant_id' => $participant->id]);
            $this->assertEquals(0, PointsHistory::where('user_id', $user->id)->count());
        }
    }

    /**
     * 6. markNoShow pada registered: status no_show, TIDAK ada baris attendance,
     *    events.participants_count turun 1 (kursi lepas), tidak ada poin,
     *    users.join_blocked_until tetap null.
     */
    public function test_event_mark_no_show_on_registered_participant(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $event, ['status' => 'registered']);
        $event->syncParticipantsCount();
        $this->assertEquals(1, $event->fresh()->participants_count);

        $result = $this->attendanceService->markNoShow($participant, $owner);

        $this->assertTrue($result['success']);
        $this->assertEquals('no_show', $participant->fresh()->status);
        $this->assertDatabaseMissing('attendances', ['participant_id' => $participant->id]);
        $this->assertEquals(0, $event->fresh()->participants_count);
        $this->assertEquals(0, PointsHistory::where('user_id', $user->id)->count());
        $this->assertNull($user->fresh()->join_blocked_until);
    }

    /**
     * 7. markNoShow pada peserta yang sudah no_show idempoten (tanpa efek ganda, participants_count tidak berubah).
     */
    public function test_event_mark_no_show_idempotent_on_already_no_show(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $event, ['status' => 'registered']);
        $event->syncParticipantsCount();

        // Pemanggilan pertama
        $this->attendanceService->markNoShow($participant, $owner);
        $countAfterFirst = $event->fresh()->participants_count;
        $this->assertEquals(0, $countAfterFirst);

        // Pemanggilan kedua (idempoten)
        $result = $this->attendanceService->markNoShow($participant, $owner);
        $this->assertTrue($result['success']);
        $this->assertEquals('no_show', $participant->fresh()->status);
        $this->assertEquals($countAfterFirst, $event->fresh()->participants_count);
    }

    /**
     * 8. markNoShow pada peserta attended melempar cannot_mark_no_show dan status tetap attended.
     */
    public function test_event_mark_no_show_on_attended_participant_throws_cannot_mark_no_show(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $event, ['status' => 'attended']);

        try {
            $this->attendanceService->markNoShow($participant, $owner);
            $this->fail('Harusnya melempar CheckinException cannot_mark_no_show');
        } catch (CheckinException $e) {
            $this->assertEquals('cannot_mark_no_show', $e->getErrorCode());
        }

        $this->assertEquals('attended', $participant->fresh()->status);
    }

    /**
     * 9. Koreksi: peserta no_show lalu check-in menjadi attended,
     *    poin diberikan sekali, participants_count naik kembali.
     */
    public function test_event_correction_from_no_show_to_attended_awards_points_and_syncs_seats(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['verification_status' => 'verified']);
        $event = $this->createEvent($community);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $event, ['status' => 'no_show']);
        $event->syncParticipantsCount();
        $this->assertEquals(0, $event->fresh()->participants_count);

        // Koreksi check-in
        $this->attendanceService->checkIn($participant, $owner, 'manual');

        $this->assertEquals('attended', $participant->fresh()->status);
        $this->assertEquals(1, $event->fresh()->participants_count);
        $user->refresh();
        $this->assertEquals((int) config('points.event_attendance_verified', 10), $user->total_points);

        // Check-in berikutnya ditolak already_checked_in
        $this->expectException(CheckinException::class);
        $this->attendanceService->checkIn($participant, $owner, 'manual');
    }

    /**
     * 10. Jendela check-in (zona WIB):
     *     - ditolak outside_window pada 31 menit sebelum mulai;
     *     - diterima tepat 30 menit sebelum mulai;
     *     - diterima di akhir jendela (24 jam setelah selesai);
     *     - ditolak sesudah itu.
     */
    public function test_event_checkin_window_boundaries_wib(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        // Event: 2026-12-01, 10:00:00 s.d. 12:00:00 WIB
        $event = $this->createEvent($community, [
            'event_date' => '2026-12-01',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'timezone' => 'WIB',
        ]);

        // Kasus 1: 31 menit sebelum mulai (09:29:00 WIB) -> Ditolak
        Carbon::setTestNow('2026-12-01 09:29:00');
        $u1 = $this->createUser();
        $p1 = $this->createParticipant($u1, $event);
        try {
            $this->attendanceService->checkIn($p1, $owner, 'manual');
            $this->fail('Seharusnya ditolak outside_window pada 31 menit sebelum mulai.');
        } catch (CheckinException $e) {
            $this->assertEquals('outside_window', $e->getErrorCode());
        }

        // Kasus 2: Tepat 30 menit sebelum mulai (09:30:00 WIB) -> Diterima
        Carbon::setTestNow('2026-12-01 09:30:00');
        $u2 = $this->createUser();
        $p2 = $this->createParticipant($u2, $event);
        $res2 = $this->attendanceService->checkIn($p2, $owner, 'manual');
        $this->assertEquals('attended', $p2->fresh()->status);

        // Kasus 3: Di akhir batas jendela persis (2026-12-02 12:00:00 WIB, 24 jam pasca selesai) -> Diterima
        Carbon::setTestNow('2026-12-02 12:00:00');
        $u3 = $this->createUser();
        $p3 = $this->createParticipant($u3, $event);
        $res3 = $this->attendanceService->checkIn($p3, $owner, 'manual');
        $this->assertEquals('attended', $p3->fresh()->status);

        // Kasus 4: 1 detik setelah akhir jendela (2026-12-02 12:00:01 WIB) -> Ditolak
        Carbon::setTestNow('2026-12-02 12:00:01');
        $u4 = $this->createUser();
        $p4 = $this->createParticipant($u4, $event);
        try {
            $this->attendanceService->checkIn($p4, $owner, 'manual');
            $this->fail('Seharusnya ditolak outside_window setelah batas 24 jam pasca selesai.');
        } catch (CheckinException $e) {
            $this->assertEquals('outside_window', $e->getErrorCode());
        }
    }

    /**
     * 11. Jendela di zona WITA dan WIT:
     *     Instan UTC yang sama menghasilkan keputusan yang berbeda sesuai zona event.
     *
     * Perhitungan:
     * - Event A (WIB, UTC+7): tanggal 2026-12-01, start_time 08:00:00 WIB.
     *   Mulai: 01:00:00 UTC. Check-in buka: 07:30:00 WIB = 00:30:00 UTC.
     * - Event B (WITA, UTC+8): tanggal 2026-12-01, start_time 08:00:00 WITA.
     *   Mulai: 00:00:00 UTC. Check-in buka: 07:30:00 WITA = 2026-11-30 23:30:00 UTC.
     *
     * Pada instan UTC: 2026-12-01 00:00:00 UTC
     * - Event B (WITA): Waktu lokal 08:00:00 WITA (sudah buka sejak 07:30:00 WITA) -> DITERIMA (status attended).
     * - Event A (WIB): Waktu lokal 07:00:00 WIB (belum buka, buka pukul 07:30:00 WIB) -> DITOLAK (outside_window).
     */
    public function test_event_checkin_window_utc_instant_differs_across_timezones_wita_and_wib(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);

        // Event A: WIB (UTC+7), jam 08:00 WIB
        $eventWIB = $this->createEvent($community, [
            'event_date' => '2026-12-01',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'timezone' => 'WIB',
        ]);

        // Event B: WITA (UTC+8), jam 08:00 WITA
        $eventWITA = $this->createEvent($community, [
            'event_date' => '2026-12-01',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'timezone' => 'WITA',
        ]);

        // Instan waktu UTC tetap: 2026-12-01 00:00:00 UTC
        Carbon::setTestNow(Carbon::parse('2026-12-01 00:00:00', 'UTC'));

        $uA = $this->createUser();
        $pWIB = $this->createParticipant($uA, $eventWIB);

        $uB = $this->createUser();
        $pWITA = $this->createParticipant($uB, $eventWITA);

        // Event WITA: waktu lokal 08:00 WITA -> diterima
        $resultWITA = $this->attendanceService->checkIn($pWITA, $owner, 'manual');
        $this->assertEquals('attended', $pWITA->fresh()->status);

        // Event WIB: waktu lokal 07:00 WIB -> ditolak outside_window
        try {
            $this->attendanceService->checkIn($pWIB, $owner, 'manual');
            $this->fail('Event WIB seharusnya ditolak outside_window pada jam 07:00 WIB.');
        } catch (CheckinException $e) {
            $this->assertEquals('outside_window', $e->getErrorCode());
        }
    }

    /**
     * 12. Jendela tidak hadir: ditolak sebelum waktu mulai event, diterima dari waktu mulai sampai 24 jam setelah selesai.
     */
    public function test_event_no_show_window_boundaries(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community, [
            'event_date' => '2026-12-01',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'timezone' => 'WIB',
        ]);

        // 1. Sebelum waktu mulai (07:59:00 WIB) -> Ditolak outside_window
        Carbon::setTestNow('2026-12-01 07:59:00');
        $u1 = $this->createUser();
        $p1 = $this->createParticipant($u1, $event);
        try {
            $this->attendanceService->markNoShow($p1, $owner);
            $this->fail('Seharusnya ditolak sebelum acara dimulai.');
        } catch (CheckinException $e) {
            $this->assertEquals('outside_window', $e->getErrorCode());
        }

        // 2. Tepat waktu mulai (08:00:00 WIB) -> Diterima
        Carbon::setTestNow('2026-12-01 08:00:00');
        $res2 = $this->attendanceService->markNoShow($p1, $owner);
        $this->assertEquals('no_show', $p1->fresh()->status);

        // 3. Tepat batas 24 jam setelah selesai (2026-12-02 10:00:00 WIB) -> Diterima
        Carbon::setTestNow('2026-12-02 10:00:00');
        $u2 = $this->createUser();
        $p2 = $this->createParticipant($u2, $event);
        $res3 = $this->attendanceService->markNoShow($p2, $owner);
        $this->assertEquals('no_show', $p2->fresh()->status);

        // 4. 1 detik setelah batas 24 jam selesai (2026-12-02 10:00:01 WIB) -> Ditolak
        Carbon::setTestNow('2026-12-02 10:00:01');
        $u3 = $this->createUser();
        $p3 = $this->createParticipant($u3, $event);
        try {
            $this->attendanceService->markNoShow($p3, $owner);
            $this->fail('Seharusnya ditolak setelah batas waktu penandaan no-show.');
        } catch (CheckinException $e) {
            $this->assertEquals('outside_window', $e->getErrorCode());
        }
    }

    /**
     * 13. event_date atau start_time kosong menghasilkan invalid_event_time pada check-in dan markNoShow.
     */
    public function test_event_missing_date_or_time_throws_invalid_event_time(): void
    {
        Carbon::setTestNow('2026-12-01 08:00:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community, [
            'event_date' => null,
            'start_time' => null,
        ]);

        $u1 = $this->createUser();
        $p1 = $this->createParticipant($u1, $event);

        try {
            $this->attendanceService->checkIn($p1, $owner, 'manual');
            $this->fail('Seharusnya melempar invalid_event_time pada checkIn.');
        } catch (CheckinException $e) {
            $this->assertEquals('invalid_event_time', $e->getErrorCode());
        }

        try {
            $this->attendanceService->markNoShow($p1, $owner);
            $this->fail('Seharusnya melempar invalid_event_time pada markNoShow.');
        } catch (CheckinException $e) {
            $this->assertEquals('invalid_event_time', $e->getErrorCode());
        }
    }

    /**
     * 14. Event draft, cancelled, tidak aktif, atau soft-deleted ditolak; komunitas tidak aktif ditolak.
     */
    public function test_event_rejected_if_inactive_draft_cancelled_deleted_or_community_inactive(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);

        // 1. Status draft -> session_cancelled
        $eventDraft = $this->createEvent($community, ['status' => 'draft']);
        $pDraft = $this->createParticipant($this->createUser(), $eventDraft);
        try {
            $this->attendanceService->checkIn($pDraft, $owner, 'manual');
            $this->fail('Draft event harusnya ditolak session_cancelled.');
        } catch (CheckinException $e) {
            $this->assertEquals('session_cancelled', $e->getErrorCode());
        }

        // 2. Status cancelled -> session_cancelled
        $eventCancelled = $this->createEvent($community, ['status' => 'cancelled']);
        $pCancelled = $this->createParticipant($this->createUser(), $eventCancelled);
        try {
            $this->attendanceService->checkIn($pCancelled, $owner, 'manual');
            $this->fail('Cancelled event harusnya ditolak session_cancelled.');
        } catch (CheckinException $e) {
            $this->assertEquals('session_cancelled', $e->getErrorCode());
        }

        // 3. Event tidak aktif (is_active = false) -> session_cancelled
        $eventInactive = $this->createEvent($community, ['is_active' => false]);
        $pInactive = $this->createParticipant($this->createUser(), $eventInactive);
        try {
            $this->attendanceService->checkIn($pInactive, $owner, 'manual');
            $this->fail('Inactive event harusnya ditolak session_cancelled.');
        } catch (CheckinException $e) {
            $this->assertEquals('session_cancelled', $e->getErrorCode());
        }

        // 4. Soft-deleted event -> session_cancelled
        $eventDeleted = $this->createEvent($community);
        $pDeleted = $this->createParticipant($this->createUser(), $eventDeleted);
        $eventDeleted->delete(); // Soft delete
        try {
            $this->attendanceService->checkIn($pDeleted, $owner, 'manual');
            $this->fail('Soft-deleted event harusnya ditolak session_cancelled.');
        } catch (CheckinException $e) {
            $this->assertEquals('wrong_session', $e->getErrorCode());
        }

        // 5. Komunitas tidak aktif -> forbidden
        $communityInactive = $this->createCommunity($owner, ['is_active' => false]);
        $eventInactComm = $this->createEvent($communityInactive);
        $pInactComm = $this->createParticipant($this->createUser(), $eventInactComm);
        try {
            $this->attendanceService->checkIn($pInactComm, $owner, 'manual');
            $this->fail('Komunitas tidak aktif harusnya ditolak forbidden.');
        } catch (CheckinException $e) {
            $this->assertEquals('forbidden', $e->getErrorCode());
        }
    }

    /**
     * 15. Actor yang bukan pemilik komunitas penyelenggara ditolak forbidden.
     */
    public function test_event_rejects_non_owner_actor_with_forbidden(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $stranger = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);
        $participant = $this->createParticipant($this->createUser(), $event);

        try {
            $this->attendanceService->checkIn($participant, $stranger, 'manual');
            $this->fail('Bukan pemilik komunitas harusnya ditolak forbidden.');
        } catch (CheckinException $e) {
            $this->assertEquals('forbidden', $e->getErrorCode());
        }

        try {
            $this->attendanceService->markNoShow($participant, $stranger);
            $this->fail('Bukan pemilik komunitas harusnya ditolak forbidden.');
        } catch (CheckinException $e) {
            $this->assertEquals('forbidden', $e->getErrorCode());
        }
    }

    /**
     * 16. User yang diblokir di komunitas (community_blocks) ditolak blocked saat check-in.
     */
    public function test_event_rejects_blocked_user_with_blocked(): void
    {
        Carbon::setTestNow('2026-12-01 08:30:00');

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        $event = $this->createEvent($community);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $event);

        // Catat blokir komunitas
        $block = new CommunityBlock();
        $block->forceFill([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'blocked_by' => $owner->id,
            'reason' => 'Pelanggaran aturan',
        ]);
        $block->save();

        try {
            $this->attendanceService->checkIn($participant, $owner, 'manual');
            $this->fail('Peserta yang diblokir harusnya ditolak blocked.');
        } catch (CheckinException $e) {
            $this->assertEquals('blocked', $e->getErrorCode());
        }
    }

    /**
     * 17. end_time kosong: waktu selesai dihitung akhir hari event_date; jendela tutup 24 jam setelahnya.
     */
    public function test_event_null_end_time_calculates_window_end_at_end_of_day_plus_24_hours(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        // Event tanpa end_time: event_date 2026-12-01
        $event = $this->createEvent($community, [
            'event_date' => '2026-12-01',
            'start_time' => '08:00:00',
            'end_time' => null,
            'timezone' => 'WIB',
        ]);

        // Jendela tutup: 2026-12-01 23:59:59 + 24 jam = 2026-12-02 23:59:59 WIB
        Carbon::setTestNow('2026-12-02 23:59:59');
        $u1 = $this->createUser();
        $p1 = $this->createParticipant($u1, $event);
        $res1 = $this->attendanceService->checkIn($p1, $owner, 'manual');
        $this->assertEquals('attended', $p1->fresh()->status);

        // 1 detik setelahnya (2026-12-03 00:00:00 WIB) -> Ditolak outside_window
        Carbon::setTestNow('2026-12-03 00:00:00');
        $u2 = $this->createUser();
        $p2 = $this->createParticipant($u2, $event);
        try {
            $this->attendanceService->checkIn($p2, $owner, 'manual');
            $this->fail('Seharusnya ditolak outside_window 24 jam setelah akhir hari.');
        } catch (CheckinException $e) {
            $this->assertEquals('outside_window', $e->getErrorCode());
        }
    }

    // =========================================================================
    // TES JADWAL (18 - 20)
    // =========================================================================

    /**
     * 18. check-in qr_scan pada jadwal hari ini dalam jendela: attended, method qr_scan;
     *     poin config points.schedule_attendance hanya bila komunitas verified DAN schedules.streak_enabled;
     *     bila salah satunya tidak terpenuhi, poin 0 dan streak tidak bertambah.
     */
    public function test_schedule_checkin_qr_scan_points_and_streak_behavior(): void
    {
        Carbon::setTestNow('2026-12-01 08:15:00'); // Di dalam sesi jadwal (08:00 - 10:00 WIB)
        $expectedPoints = (int) config('points.schedule_attendance', 30);

        // Kasus A: verified DAN streak_enabled = true -> Poin + Streak diberikan
        $ownerA = $this->createUser(['role' => 'community_owner']);
        $commA = $this->createCommunity($ownerA, ['verification_status' => 'verified', 'sport_category' => 'running']);
        $schA = $this->createSchedule($commA, ['date' => '2026-12-01', 'streak_enabled' => true]);
        $uA = $this->createUser();
        $pA = $this->createParticipant($uA, $schA);

        $resA = $this->attendanceService->checkIn($pA, $ownerA, 'qr_scan');
        $this->assertEquals('attended', $pA->fresh()->status);
        $this->assertEquals('qr_scan', $resA['method']);
        $this->assertTrue($resA['points_awarded']);
        $this->assertEquals($expectedPoints, $resA['points_amount']);
        $this->assertEquals(1, $resA['current_streak']);
        $this->assertEquals($expectedPoints, $uA->fresh()->total_points);

        // Kasus B: unverified DAN streak_enabled = true -> Poin 0, Streak tidak bertambah
        $ownerB = $this->createUser(['role' => 'community_owner']);
        $commB = $this->createCommunity($ownerB, ['verification_status' => 'pending', 'sport_category' => 'running']);
        $schB = $this->createSchedule($commB, ['date' => '2026-12-01', 'streak_enabled' => true]);
        $uB = $this->createUser();
        $pB = $this->createParticipant($uB, $schB);

        $resB = $this->attendanceService->checkIn($pB, $ownerB, 'qr_scan');
        $this->assertEquals('attended', $pB->fresh()->status);
        $this->assertFalse($resB['points_awarded']);
        $this->assertEquals(0, $resB['points_amount']);
        $this->assertEquals(0, $resB['current_streak']);
        $this->assertEquals(0, $uB->fresh()->total_points);
        $this->assertDatabaseMissing('streaks', ['user_id' => $uB->id]);

        // Kasus C: verified DAN streak_enabled = false -> Poin 0, Streak tidak bertambah
        $ownerC = $this->createUser(['role' => 'community_owner']);
        $commC = $this->createCommunity($ownerC, ['verification_status' => 'verified', 'sport_category' => 'running']);
        $schC = $this->createSchedule($commC, ['date' => '2026-12-01', 'streak_enabled' => false]);
        $uC = $this->createUser();
        $pC = $this->createParticipant($uC, $schC);

        $resC = $this->attendanceService->checkIn($pC, $ownerC, 'qr_scan');
        $this->assertEquals('attended', $pC->fresh()->status);
        $this->assertFalse($resC['points_awarded']);
        $this->assertEquals(0, $resC['points_amount']);
        $this->assertEquals(0, $resC['current_streak']);
        $this->assertEquals(0, $uC->fresh()->total_points);
        $this->assertDatabaseMissing('streaks', ['user_id' => $uC->id]);
    }

    /**
     * 19. check-in kedua melempar already_checked_in tanpa poin tambahan;
     *     check-in manual pada peserta yang sudah QR tidak menambah poin.
     */
    public function test_schedule_second_checkin_throws_already_checked_in_without_duplicate_points(): void
    {
        Carbon::setTestNow('2026-12-01 08:15:00');
        $expectedPoints = (int) config('points.schedule_attendance', 30);

        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner, ['verification_status' => 'verified']);
        $schedule = $this->createSchedule($community, ['date' => '2026-12-01', 'streak_enabled' => true]);
        $user = $this->createUser();
        $participant = $this->createParticipant($user, $schedule);

        // Presensi pertama via qr_scan
        $this->attendanceService->checkIn($participant, $owner, 'qr_scan');
        $this->assertEquals($expectedPoints, $user->fresh()->total_points);

        // Presensi kedua via manual
        try {
            $this->attendanceService->checkIn($participant, $owner, 'manual');
            $this->fail('Presensi kedua harusnya melempar already_checked_in');
        } catch (CheckinException $e) {
            $this->assertEquals('already_checked_in', $e->getErrorCode());
        }

        // Poin tidak bertambah
        $this->assertEquals($expectedPoints, $user->fresh()->total_points);
        $this->assertEquals(1, PointsHistory::where('user_id', $user->id)->count());
    }

    /**
     * 20. di luar jendela waktu jadwal ditolak outside_window;
     *     jadwal dibatalkan ditolak session_cancelled;
     *     peserta bukan registered ditolak not_registered.
     */
    public function test_schedule_rejects_outside_window_cancelled_schedule_and_ineligible_participant(): void
    {
        $owner = $this->createUser(['role' => 'community_owner']);
        $community = $this->createCommunity($owner);
        // Jadwal: 2026-12-01 08:00:00 s.d. 10:00:00 WIB
        $schedule = $this->createSchedule($community, [
            'date' => '2026-12-01',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);

        // 1. Di luar jendela waktu (31 menit sebelum jadwal dimulai = 07:29:00 WIB)
        Carbon::setTestNow('2026-12-01 07:29:00');
        $u1 = $this->createUser();
        $p1 = $this->createParticipant($u1, $schedule);
        try {
            $this->attendanceService->checkIn($p1, $owner, 'qr_scan');
            $this->fail('Seharusnya ditolak outside_window.');
        } catch (CheckinException $e) {
            $this->assertEquals('outside_window', $e->getErrorCode());
        }

        // 2. Jadwal dibatalkan (cancelled_at diisi atau status cancelled)
        Carbon::setTestNow('2026-12-01 08:30:00');
        $cancelledSchedule = $this->createSchedule($community, [
            'date' => '2026-12-01',
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);
        $u2 = $this->createUser();
        $p2 = $this->createParticipant($u2, $cancelledSchedule);
        try {
            $this->attendanceService->checkIn($p2, $owner, 'qr_scan');
            $this->fail('Seharusnya ditolak session_cancelled.');
        } catch (CheckinException $e) {
            $this->assertEquals('session_cancelled', $e->getErrorCode());
        }

        // 3. Status peserta bukan registered (misalnya cancelled)
        $u3 = $this->createUser();
        $p3 = $this->createParticipant($u3, $schedule, ['status' => 'cancelled']);
        try {
            $this->attendanceService->checkIn($p3, $owner, 'qr_scan');
            $this->fail('Seharusnya ditolak not_registered.');
        } catch (CheckinException $e) {
            $this->assertEquals('not_registered', $e->getErrorCode());
        }
    }
}
