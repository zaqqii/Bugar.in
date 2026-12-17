<?php

namespace Tests\Unit;

use App\Models\Event;
use App\Models\Participant;
use App\Models\Schedule;
use App\Services\ActivityOverlapService;
use Carbon\Carbon;
use Tests\TestCase;

class ProviderScheduleEventAndOverlapTest extends TestCase
{
    public function test_schedule_labels_cancellation_and_unlimited_capacity_helpers(): void
    {
        $schedule = new Schedule([
            'level' => Schedule::LEVEL_BEGINNER,
            'day_of_week' => 'saturday',
            'date' => null,
            'status' => 'open',
            'capacity' => null,
        ]);

        $this->assertSame('Pemula', $schedule->levelLabel());
        $this->assertStringContainsString('emerald', $schedule->levelBadgeClass());
        $this->assertSame('Sabtu', $schedule->dayLabel());
        $this->assertSame('WIB', $schedule->timezoneLabel());
        $this->assertFalse($schedule->isCancelled());
        $this->assertFalse($schedule->isFull());
        $this->assertNull($schedule->remainingSlots());
        $this->assertSame(0, $schedule->fillPercentage());

        $cancelled = new Schedule(['status' => 'cancelled']);
        $this->assertTrue($cancelled->isCancelled());
    }

    public function test_event_timezone_media_url_and_overlap_end_time_fallback(): void
    {
        config(['schedules.default_event_duration_minutes' => 120]);

        $eventWita = new Event([
            'timezone' => 'WITA',
            'event_date' => '2026-08-15',
            'start_time' => '07:00:00',
            'end_time' => null,
            'capacity' => null,
            'cover_image' => 'events/covers/run.jpg',
            'qris_image' => 'https://cdn.example.com/qris.png',
        ]);

        $this->assertSame('Asia/Makassar', $eventWita->timezoneName());
        $this->assertSame('WITA', $eventWita->timezoneLabel());
        $this->assertSame('07:00', $eventWita->startsAt()?->format('H:i'));
        $this->assertSame('09:00', $eventWita->overlapEndsAt()?->format('H:i'));
        $this->assertFalse($eventWita->isFull());
        $this->assertNull($eventWita->remainingSeats());
        $this->assertStringContainsString('media/events/covers/run.jpg', (string) $eventWita->cover_url);
        $this->assertSame('https://cdn.example.com/qris.png', $eventWita->qris_url);

        $eventWit = new Event(['timezone' => 'WIT']);
        $this->assertSame('Asia/Jayapura', $eventWit->timezoneName());
        $this->assertSame('WIT', $eventWit->timezoneLabel());
    }

    public function test_participant_status_labels_colors_and_constants(): void
    {
        $cases = [
            'registered' => ['Terdaftar', 'blue'],
            'waiting_list' => ['Menunggu Konfirmasi', 'amber'],
            'waiting_payment' => ['Menunggu Pembayaran', 'orange'],
            'cancelled' => ['Dibatalkan', 'slate'],
            'attended' => ['Hadir', 'emerald'],
            'no_show' => ['Tidak Hadir', 'red'],
        ];

        foreach ($cases as $status => [$expectedLabel, $expectedColor]) {
            $participant = new Participant(['status' => $status]);
            $this->assertSame($expectedLabel, $participant->statusLabel());
            $this->assertSame($expectedColor, $participant->statusColor());
        }

        $this->assertContains('registered', Participant::SEAT_STATUSES);
        $this->assertContains('waiting_payment', Participant::SEAT_STATUSES);
        $this->assertNotContains('attended', Participant::CANCELLABLE_STATUSES);
    }

    public function test_activity_overlap_service_detects_conflicts_including_cross_timezone(): void
    {
        $service = new ActivityOverlapService();

        // Tumpang tindih sebagian
        $aStart = Carbon::parse('2026-08-15 07:00:00', 'Asia/Jakarta');
        $aEnd = Carbon::parse('2026-08-15 09:00:00', 'Asia/Jakarta');
        $bStart = Carbon::parse('2026-08-15 08:30:00', 'Asia/Jakarta');
        $bEnd = Carbon::parse('2026-08-15 10:30:00', 'Asia/Jakarta');
        $this->assertTrue($service->overlaps($aStart, $aEnd, $bStart, $bEnd));

        // Tepat berurutan (09:00 selesai, 09:00 mulai) TIDAK bentrok
        $cStart = Carbon::parse('2026-08-15 09:00:00', 'Asia/Jakarta');
        $cEnd = Carbon::parse('2026-08-15 11:00:00', 'Asia/Jakarta');
        $this->assertFalse($service->overlaps($aStart, $aEnd, $cStart, $cEnd));

        // Lintas zona waktu: 09:30 WITA = 08:30 WIB (bentrok dengan 07:00-09:00 WIB)
        $witaStart = Carbon::parse('2026-08-15 09:30:00', 'Asia/Makassar');
        $witaEnd = Carbon::parse('2026-08-15 11:00:00', 'Asia/Makassar');
        $this->assertTrue($service->overlaps($aStart, $aEnd, $witaStart, $witaEnd));
    }
}
