<?php

namespace App\Services;

use App\Exceptions\CheckinException;
use App\Models\Attendance;
use App\Models\CommunityBlock;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PointsHistory;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceService
{
    public function __construct(
        protected StreakService $streakService,
        protected PointsAwardService $pointsAwardService
    ) {}

    /**
     * Memproses check-in peserta pada sesi jadwal atau event komunitas.
     * Dilakukan dalam satu DB::transaction dengan lock baku (User -> Kegiatan -> Participant)
     * untuk mencegah race condition dan deadlock.
     *
     * @param Participant $participant
     * @param User $actor (Penyedia yang memindai / memverifikasi)
     * @param string $method ('qr_scan' atau 'manual')
     * @return array
     * @throws CheckinException
     */
    public function checkIn(Participant $participant, User $actor, string $method): array
    {
        $pInitial = Participant::where('id', $participant->id)->first();
        if (!$pInitial) {
            throw new CheckinException('not_registered', 'Data pendaftaran peserta tidak ditemukan.');
        }

        if ($pInitial->participatable_type === Schedule::class) {
            return $this->processScheduleCheckin($pInitial, $actor, $method);
        } elseif ($pInitial->participatable_type === Event::class) {
            return $this->processEventCheckin($pInitial, $actor, $method);
        } else {
            throw new CheckinException('wrong_session', 'Tipe kegiatan tidak valid untuk check-in.');
        }
    }

    /**
     * Memproses penandaan Tidak Hadir (no_show) untuk peserta event oleh penyedia komunitas.
     * Sesuai keputusan produk:
     * - Hanya untuk event.
     * - Hanya peserta berstatus registered yang boleh ditandai.
     * - Peserta attended tidak boleh diubah menjadi no_show.
     * - Penandaan ulang no_show bersifat idempoten (sukses tanpa efek samping).
     * - Tidak membuat baris di tabel attendances.
     * - Melepas kursi event via Event::syncParticipantsCount().
     * - Tidak ada penalti blokir join.
     *
     * @param Participant $participant
     * @param User $actor
     * @return array
     * @throws CheckinException
     */
    public function markNoShow(Participant $participant, User $actor): array
    {
        $pInitial = Participant::where('id', $participant->id)->first();
        if (!$pInitial) {
            throw new CheckinException('not_registered', 'Data pendaftaran peserta tidak ditemukan.');
        }

        if ($pInitial->participatable_type !== Event::class) {
            throw new CheckinException('wrong_session', 'Penandaan tidak hadir manual saat ini hanya didukung untuk event.');
        }

        $auditOldStatus = null;
        $eventParticipant = null;

        $result = DB::transaction(function () use ($pInitial, $actor, &$auditOldStatus, &$eventParticipant) {
            // Urutan lock baku: 1. User, 2. Event, 3. Participant
            $user = User::where('id', $pInitial->user_id)->lockForUpdate()->first();
            if (!$user || !$user->is_active) {
                throw new CheckinException('forbidden', 'Akun peserta tidak aktif.');
            }

            $event = Event::where('id', $pInitial->participatable_id)->lockForUpdate()->first();
            if (!$event) {
                throw new CheckinException('wrong_session', 'Event tidak ditemukan.');
            }

            if (!$event->is_active || $event->trashed()) {
                throw new CheckinException('session_cancelled', 'Event ini sedang dinonaktifkan atau telah dihapus.');
            }

            if (!in_array($event->status, ['published', 'registration_closed', 'ongoing', 'completed'], true)) {
                throw new CheckinException('session_cancelled', "Penandaan tidak hadir tidak dapat dilakukan karena status event adalah '{$event->status}'.");
            }

            $community = $event->community;
            if (!$community || !$community->is_active) {
                throw new CheckinException('forbidden', 'Komunitas penyelenggara event sedang dinonaktifkan.');
            }

            if ((int) $community->owner_id !== (int) $actor->id) {
                throw new CheckinException('forbidden', 'Anda tidak memiliki hak akses untuk menandai kehadiran pada event ini.');
            }

            // Kunci participant dan verifikasi status
            $p = Participant::where('id', $pInitial->id)->lockForUpdate()->first();
            if (!$p) {
                throw new CheckinException('not_registered', 'Data pendaftaran peserta tidak ditemukan.');
            }

            if ($p->participatable_type !== Event::class || (int) $p->participatable_id !== (int) $event->id) {
                throw new CheckinException('wrong_session', 'Peserta tidak terdaftar pada event ini.');
            }

            // Peserta attended TIDAK boleh dijadikan no_show (butuh pembalikan poin, ditunda; tolak dengan kode galat yang jelas)
            if ($p->status === 'attended') {
                throw new CheckinException('cannot_mark_no_show', 'Peserta sudah berstatus hadir dan tidak dapat diubah menjadi tidak hadir.');
            }

            // no_show yang ditandai ulang bersifat idempoten (balikan sukses tanpa efek)
            if ($p->status === 'no_show') {
                return [
                    'success' => true,
                    'participant' => $p,
                    'user' => $user,
                    'message' => "Peserta {$user->name} sudah berstatus Tidak Hadir.",
                ];
            }

            // Hanya peserta registered yang boleh ditandai
            if ($p->status !== 'registered') {
                throw new CheckinException(
                    'not_registered',
                    "Status peserta adalah '{$p->statusLabel()}'. Hanya peserta terdaftar yang dapat ditandai tidak hadir."
                );
            }

            // Jendela waktu: dari waktu mulai sampai 24 jam setelah waktu selesai
            $window = $event->attendanceWindow();
            if (!$window) {
                throw new CheckinException('invalid_event_time', 'Jadwal pelaksanaan event belum ditentukan secara lengkap.');
            }

            $tz = $window['timezone'];
            $tzLabel = $event->timezoneLabel();
            $now = Carbon::now($tz);

            if ($now->lt($window['noshow_start'])) {
                $openTime = $window['noshow_start']->format('H:i');
                throw new CheckinException('outside_window', "Penandaan tidak hadir belum dibuka. Penandaan dapat dilakukan mulai pukul {$openTime} {$tzLabel} (waktu acara dimulai).");
            }

            if ($now->gt($window['noshow_end'])) {
                $closeTime = $window['noshow_end']->format('H:i');
                throw new CheckinException('outside_window', "Batas waktu penandaan tidak hadir event telah berakhir pada pukul {$closeTime} {$tzLabel}.");
            }

            $auditOldStatus = $p->status;
            $p->status = 'no_show';
            $p->save();

            // Sinkronkan kursi event (no_show melepas kursi)
            $event->syncParticipantsCount();

            $eventParticipant = $p;

            return [
                'success' => true,
                'participant' => $p,
                'user' => $user,
                'message' => "Peserta {$user->name} berhasil ditandai Tidak Hadir.",
            ];
        });

        // Audit log SETELAH transaksi commit
        if (class_exists(AuditLogger::class) && $eventParticipant && $auditOldStatus !== 'no_show') {
            try {
                AuditLogger::record('attendance.event_no_show', $eventParticipant, ['status' => $auditOldStatus], ['status' => 'no_show']);
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log attendance no_show: ' . $e->getMessage());
            }
        }

        return $result;
    }

    /**
     * Memproses penandaan Tidak Hadir (no_show) untuk satu peserta jadwal oleh penyedia komunitas.
     * Tanpa poin dan tanpa progres streak.
     *
     * @throws CheckinException
     */
    public function markScheduleNoShow(Participant $participant, User $actor): array
    {
        $pInitial = Participant::where('id', $participant->id)->first();
        if (!$pInitial) {
            throw new CheckinException('not_registered', 'Data pendaftaran peserta tidak ditemukan.');
        }

        if ($pInitial->participatable_type !== Schedule::class) {
            throw new CheckinException('wrong_session', 'Peserta tidak terdaftar pada sesi jadwal.');
        }

        $auditOldStatus = null;
        $scheduleParticipant = null;
        $tz = config('app.timezone', 'Asia/Jakarta');

        $result = DB::transaction(function () use ($pInitial, $actor, $tz, &$auditOldStatus, &$scheduleParticipant) {
            // Urutan lock baku: 1. User, 2. Schedule, 3. Participant
            $user = User::where('id', $pInitial->user_id)->lockForUpdate()->first();
            if (!$user || !$user->is_active) {
                throw new CheckinException('forbidden', 'Akun peserta tidak aktif.');
            }

            $schedule = Schedule::where('id', $pInitial->participatable_id)->lockForUpdate()->first();
            if (!$schedule) {
                throw new CheckinException('wrong_session', 'Jadwal sesi tidak ditemukan.');
            }

            $community = $schedule->community;
            if (!$community || (int) $community->owner_id !== (int) $actor->id) {
                throw new CheckinException('forbidden', 'Anda tidak memiliki hak akses untuk menandai kehadiran pada jadwal ini.');
            }

            if ($schedule->isCancelled() || !$schedule->is_active) {
                throw new CheckinException('session_cancelled', 'Sesi jadwal ini telah dibatalkan atau dinonaktifkan.');
            }

            $p = Participant::where('id', $pInitial->id)->lockForUpdate()->first();
            if (!$p) {
                throw new CheckinException('not_registered', 'Data pendaftaran peserta tidak ditemukan.');
            }

            if ($p->participatable_type !== Schedule::class || (int) $p->participatable_id !== (int) $schedule->id) {
                throw new CheckinException('wrong_session', 'Peserta tidak terdaftar pada sesi jadwal ini.');
            }

            if ($p->status === 'attended') {
                throw new CheckinException('cannot_mark_no_show', 'Peserta sudah berstatus hadir dan tidak dapat diubah menjadi tidak hadir.');
            }

            if ($p->status === 'no_show') {
                return [
                    'success' => true,
                    'participant' => $p,
                    'user' => $user,
                    'message' => "Peserta {$user->name} sudah berstatus Tidak Hadir.",
                ];
            }

            if ($p->status !== 'registered') {
                throw new CheckinException(
                    'not_registered',
                    "Status peserta adalah '{$p->statusLabel()}'. Hanya peserta terdaftar yang dapat ditandai tidak hadir."
                );
            }

            if (Carbon::now($tz)->lt($schedule->startsAt())) {
                $openTime = $schedule->startsAt()->format('H:i');
                throw new CheckinException('outside_window', "Penandaan tidak hadir belum dibuka sebelum sesi dimulai pukul {$openTime} WIB.");
            }

            $auditOldStatus = $p->status;
            $p->status = 'no_show';
            $p->save();

            $schedule->syncStatus();
            $scheduleParticipant = $p;

            return [
                'success' => true,
                'participant' => $p,
                'user' => $user,
                'message' => "Peserta {$user->name} berhasil ditandai Tidak Hadir.",
            ];
        });

        if (class_exists(AuditLogger::class) && $scheduleParticipant && $auditOldStatus !== 'no_show') {
            try {
                AuditLogger::record('attendance.schedule_no_show', $scheduleParticipant, ['status' => $auditOldStatus], ['status' => 'no_show']);
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log schedule no_show: ' . $e->getMessage());
            }
        }

        return $result;
    }

    /**
     * Penandaan no_show massal yang idempoten untuk jadwal ber-streak komunitas terverifikasi
     * yang telah melewati waktu berakhir + masa toleransi (default 30 menit).
     *
     * @return array{schedules_processed: int, participants_marked: int}
     */
    public function markOverdueScheduleNoShows(?Schedule $onlySchedule = null): array
    {
        if (!config('schedules.no_show_enforcement', false)) {
            return ['schedules_processed' => 0, 'participants_marked' => 0];
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $toleranceMinutes = (int) config('schedules.no_show_tolerance_minutes', 30);
        $lookbackDays = (int) config('schedules.no_show_lookback_days', 7);
        $lookbackCutoff = $now->copy()->subDays($lookbackDays);
        $todayStr = $now->toDateString();
        $minDateStr = $lookbackCutoff->copy()->subDay()->toDateString();

        $schedulesProcessed = 0;
        $participantsMarked = 0;

        $query = Schedule::query()
            ->where('streak_enabled', true)
            ->where('is_active', true)
            ->whereNull('cancelled_at')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('date')
            ->whereNotNull('end_time')
            ->whereDate('date', '>=', $minDateStr)
            ->whereDate('date', '<=', $todayStr)
            ->whereHas('community', function ($q) {
                $q->where('is_active', true)
                  ->where('verification_status', 'verified');
            })
            ->whereHas('participants', function ($q) {
                $q->where('status', 'registered');
            });

        if ($onlySchedule !== null) {
            $query->whereKey($onlySchedule->getKey());
        }

        $query->chunkById(50, function ($schedules) use ($now, $toleranceMinutes, $lookbackCutoff, $tz, &$schedulesProcessed, &$participantsMarked): void {
            foreach ($schedules as $candidate) {
                $deadline = $candidate->endsAt()->copy()->addMinutes($toleranceMinutes);
                if ($now->lt($deadline) || $deadline->lt($lookbackCutoff)) {
                    continue;
                }

                $markedInSchedule = 0;

                Participant::where('participatable_type', Schedule::class)
                    ->where('participatable_id', $candidate->getKey())
                    ->where('status', 'registered')
                    ->select(['id', 'user_id', 'participatable_id'])
                    ->chunkById(50, function ($participants) use ($candidate, $now, $toleranceMinutes, $lookbackCutoff, $tz, &$markedInSchedule): void {
                        foreach ($participants as $participantCandidate) {
                            $marked = $this->markSingleOverdueScheduleParticipant(
                                (int) $participantCandidate->user_id,
                                (int) $candidate->getKey(),
                                (int) $participantCandidate->getKey(),
                                $now,
                                $toleranceMinutes,
                                $lookbackCutoff,
                                $tz
                            );

                            if ($marked) {
                                $markedInSchedule++;
                            }
                        }
                    });

                if ($markedInSchedule > 0) {
                    $schedulesProcessed++;
                    $participantsMarked += $markedInSchedule;
                }
            }
        });

        return [
            'schedules_processed' => $schedulesProcessed,
            'participants_marked' => $participantsMarked,
        ];
    }

    /**
     * Tandai satu peserta overdue dalam transaksi tersendiri dengan urutan lock baku:
     * 1. User -> 2. Schedule -> 3. Participant.
     */
    private function markSingleOverdueScheduleParticipant(
        int $userId,
        int $scheduleId,
        int $participantId,
        Carbon $now,
        int $toleranceMinutes,
        Carbon $lookbackCutoff,
        string $tz
    ): bool {
        return DB::transaction(function () use ($userId, $scheduleId, $participantId, $now, $toleranceMinutes, $lookbackCutoff, $tz): bool {
            // Urutan lock baku: 1. User, 2. Schedule, 3. Participant
            $user = User::where('id', $userId)->lockForUpdate()->first();
            if (!$user) {
                return false;
            }

            $schedule = Schedule::whereKey($scheduleId)->lockForUpdate()->first();
            if (
                !$schedule
                || !$schedule->streak_enabled
                || !$schedule->is_active
                || $schedule->isCancelled()
            ) {
                return false;
            }

            $community = $schedule->community;
            if (!$community || !$community->is_active || $community->verification_status !== 'verified') {
                return false;
            }

            $deadline = $schedule->endsAt()->copy()->addMinutes($toleranceMinutes);
            if ($now->lt($deadline) || $deadline->lt($lookbackCutoff)) {
                return false;
            }

            $participant = Participant::whereKey($participantId)->lockForUpdate()->first();
            if (
                !$participant
                || $participant->participatable_type !== Schedule::class
                || (int) $participant->participatable_id !== (int) $schedule->id
                || (int) $participant->user_id !== (int) $user->id
                || $participant->status !== 'registered'
            ) {
                return false;
            }

            $participant->status = 'no_show';
            $participant->save();

            $schedule->syncStatus();

            $windowDays = (int) config('schedules.no_show_window_days', 30);
            $threshold = (int) config('schedules.no_show_threshold', 3);
            $durationMonths = (int) config('schedules.block_duration_months', 1);
            $cutoffDate = Carbon::now($tz)->subDays($windowDays)->toDateString();

            $noShowCount = Participant::where('user_id', $user->id)
                ->where('participatable_type', Schedule::class)
                ->where('status', 'no_show')
                ->whereHasMorph('participatable', [Schedule::class], function ($q) use ($cutoffDate) {
                    $q->whereDate('date', '>=', $cutoffDate);
                })
                ->count();

            if ($noShowCount >= $threshold) {
                if (!$user->join_blocked_until || $user->join_blocked_until->isPast()) {
                    $user->update([
                        'join_blocked_until' => Carbon::now($tz)->addMonths($durationMonths),
                    ]);
                }
            }

            return true;
        });
    }

    /**
     * Memproses absensi untuk sesi jadwal.
     * Logika dan pesan galat sama persis dengan perilaku sebelumnya.
     */
    protected function processScheduleCheckin(Participant $pInitial, User $actor, string $method): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);

        return DB::transaction(function () use ($pInitial, $actor, $method, $tz, $now) {
            // Urutan lock baku: 1. User, 2. Schedule, 3. Participant
            $user = User::where('id', $pInitial->user_id)->lockForUpdate()->first();
            if (!$user || !$user->is_active) {
                throw new CheckinException('forbidden', 'Akun peserta tidak aktif.');
            }

            $schedule = Schedule::where('id', $pInitial->participatable_id)->lockForUpdate()->first();
            if (!$schedule) {
                throw new CheckinException('wrong_session', 'Jadwal sesi tidak ditemukan.');
            }

            if ($schedule->isCancelled() || $schedule->status === 'completed' || $schedule->cancelled_at !== null) {
                throw new CheckinException('session_cancelled', 'Sesi jadwal ini telah dibatalkan atau telah selesai.');
            }

            if (!$schedule->is_active) {
                throw new CheckinException('session_cancelled', 'Sesi jadwal ini sedang dinonaktifkan.');
            }

            $community = $schedule->community;
            if (!$community || !$community->is_active) {
                throw new CheckinException('forbidden', 'Komunitas penyelenggara jadwal sedang dinonaktifkan.');
            }

            // Kunci participant dan verifikasi status & tipe
            $p = Participant::where('id', $pInitial->id)->lockForUpdate()->first();
            if (!$p) {
                throw new CheckinException('not_registered', 'Data pendaftaran peserta tidak ditemukan.');
            }

            if ($p->participatable_type !== Schedule::class) {
                throw new CheckinException('wrong_session', 'Check-in ini hanya berlaku untuk sesi jadwal komunitas.');
            }

            if ($p->status === 'attended') {
                $att = Attendance::where('participant_id', $p->id)->first();
                $timeStr = $att && $att->check_in_at ? $att->check_in_at->timezone($tz)->format('H:i') : '';
                throw new CheckinException(
                    'already_checked_in',
                    'Peserta sudah melakukan check-in' . ($timeStr ? " pada pukul {$timeStr} WIB." : '.')
                );
            }

            if ($p->status !== 'registered') {
                throw new CheckinException(
                    'not_registered',
                    "Status peserta adalah '{$p->statusLabel()}'. Hanya peserta terdaftar yang dapat check-in."
                );
            }

            // Periksa tanggal hari ini dan jendela waktu check-in
            $todayStr = $now->toDateString();
            $scheduleDateStr = $schedule->date instanceof Carbon ? $schedule->date->format('Y-m-d') : (string) $schedule->date;

            if ($scheduleDateStr !== $todayStr) {
                $formattedDate = Carbon::parse($scheduleDateStr, $tz)->locale('id')->isoFormat('D MMMM Y');
                throw new CheckinException('outside_window', "Sesi jadwal ini dijadwalkan pada {$formattedDate}, bukan hari ini.");
            }

            $windowBeforeMinutes = (int) config('schedules.checkin_window_before_minutes', 30);
            $windowStart = $schedule->startsAt()->subMinutes($windowBeforeMinutes);
            $windowEnd = $schedule->endsAt();

            if ($now->lt($windowStart)) {
                $openTime = $windowStart->format('H:i');
                throw new CheckinException('outside_window', "Check-in belum dibuka. Check-in dibuka mulai pukul {$openTime} WIB (30 menit sebelum sesi dimulai).");
            }

            if ($now->gt($windowEnd)) {
                $endTime = $windowEnd->format('H:i');
                throw new CheckinException('outside_window', "Sesi telah berakhir pada pukul {$endTime} WIB. Check-in sudah ditutup.");
            }

            // Periksa user peserta aktif & tidak diblokir di komunitas
            $isBlocked = CommunityBlock::where('community_id', $community->id)
                ->where('user_id', $user->id)
                ->active()
                ->exists();

            if ($isBlocked) {
                throw new CheckinException('blocked', "Peserta telah diblokir dari komunitas {$community->name}.");
            }

            // Periksa apakah sudah ada attendance untuk participant ini
            $existingAttendance = Attendance::where('participant_id', $p->id)->first();
            if ($existingAttendance) {
                $timeStr = $existingAttendance->check_in_at ? $existingAttendance->check_in_at->timezone($tz)->format('H:i') : '';
                throw new CheckinException(
                    'already_checked_in',
                    'Peserta sudah melakukan check-in' . ($timeStr ? " pada pukul {$timeStr} WIB." : '.')
                );
            }

            // Catat attendance dan update status participant
            $attendance = new Attendance();
            $attendance->participant_id = $p->id;
            $attendance->marked_by = $actor->id;
            $attendance->check_in_at = $now;
            $attendance->method = in_array($method, ['qr_scan', 'manual'], true) ? $method : 'manual';
            $attendance->save();

            $p->status = 'attended';
            $p->save();

            // Poin dan streak HANYA jika komunitas verified & schedule streak_enabled
            $pointsAwarded = false;
            $pointsAmount = 0;
            $currentStreak = 0;

            $isVerified = ($community->verification_status === 'verified');
            $isStreakEnabled = (bool) $schedule->streak_enabled;

            if ($isVerified && $isStreakEnabled) {
                $pointsHistory = $this->pointsAwardService->awardAttendance($p);

                $streak = $this->streakService->recordWeeklyAttendance($user, $community->sport_category);
                $currentStreak = (int) $streak->current_streak;

                if ($pointsHistory) {
                    $pointsAwarded = true;
                    $pointsAmount = (int) $pointsHistory->points;
                    $user->refresh();
                }
            } else {
                $currentStreak = (int) $this->streakService->summary($user)['current_weeks'];
            }

            return [
                'user' => $user,
                'participant' => $p,
                'attendance' => $attendance,
                'check_in_at' => $attendance->check_in_at,
                'check_in_at_formatted' => $now->format('H:i'),
                'points_awarded' => $pointsAwarded,
                'points_amount' => $pointsAmount,
                'current_streak' => $currentStreak,
                'total_points' => (int) $user->total_points,
                'method' => $attendance->method,
            ];
        });
    }

    /**
     * Memproses absensi untuk event.
     * Sesuai keputusan produk:
     * - Absensi manual oleh pemilik komunitas penyelenggara.
     * - Mengizinkan status registered atau koreksi dari no_show.
     * - Jendela waktu: 30 menit sebelum mulai s.d. 24 jam setelah selesai (zona waktu event).
     * - Poin via PointsAwardService (10 verified / 5 unverified, tanpa syarat streak_enabled).
     * - Streak mingguan hanya bila komunitas verified.
     * - Sinkronisasi kursi event via syncParticipantsCount().
     */
    protected function processEventCheckin(Participant $pInitial, User $actor, string $method): array
    {
        $auditOldStatus = null;
        $eventParticipant = null;

        $result = DB::transaction(function () use ($pInitial, $actor, $method, &$auditOldStatus, &$eventParticipant) {
            // Urutan lock baku: 1. User, 2. Event, 3. Participant
            $user = User::where('id', $pInitial->user_id)->lockForUpdate()->first();
            if (!$user || !$user->is_active) {
                throw new CheckinException('forbidden', 'Akun peserta tidak aktif.');
            }

            $event = Event::where('id', $pInitial->participatable_id)->lockForUpdate()->first();
            if (!$event) {
                throw new CheckinException('wrong_session', 'Event tidak ditemukan.');
            }

            if (!$event->is_active || $event->trashed()) {
                throw new CheckinException('session_cancelled', 'Event ini sedang dinonaktifkan atau telah dihapus.');
            }

            if (!in_array($event->status, ['published', 'registration_closed', 'ongoing', 'completed'], true)) {
                throw new CheckinException('session_cancelled', "Presensi tidak dapat dilakukan karena status event adalah '{$event->status}'.");
            }

            $community = $event->community;
            if (!$community || !$community->is_active) {
                throw new CheckinException('forbidden', 'Komunitas penyelenggara event sedang dinonaktifkan.');
            }

            if ((int) $community->owner_id !== (int) $actor->id) {
                throw new CheckinException('forbidden', 'Anda tidak memiliki hak akses untuk menandai kehadiran pada event ini.');
            }

            // Kunci participant dan verifikasi status & tipe
            $p = Participant::where('id', $pInitial->id)->lockForUpdate()->first();
            if (!$p) {
                throw new CheckinException('not_registered', 'Data pendaftaran peserta tidak ditemukan.');
            }

            if ($p->participatable_type !== Event::class || (int) $p->participatable_id !== (int) $event->id) {
                throw new CheckinException('wrong_session', 'Peserta tidak terdaftar pada event ini.');
            }

            $tz = $event->timezoneName();
            $tzLabel = $event->timezoneLabel();
            $now = Carbon::now($tz);

            if ($p->status === 'attended') {
                $att = Attendance::where('participant_id', $p->id)->first();
                $timeStr = $att && $att->check_in_at ? $att->check_in_at->timezone($tz)->format('H:i') : '';
                throw new CheckinException(
                    'already_checked_in',
                    'Peserta sudah melakukan check-in' . ($timeStr ? " pada pukul {$timeStr} {$tzLabel}." : '.')
                );
            }

            // Hanya registered atau no_show (koreksi no_show ke hadir) yang diperbolehkan
            if (!in_array($p->status, ['registered', 'no_show'], true)) {
                throw new CheckinException(
                    'not_registered',
                    "Status peserta adalah '{$p->statusLabel()}'. Hanya peserta terdaftar yang dapat check-in."
                );
            }

            // Jendela waktu event (30 menit sebelum mulai s.d. 24 jam setelah selesai)
            $window = $event->attendanceWindow();
            if (!$window) {
                throw new CheckinException('invalid_event_time', 'Jadwal pelaksanaan event belum ditentukan secara lengkap.');
            }

            if ($now->lt($window['checkin_start'])) {
                $openTime = $window['checkin_start']->format('H:i');
                throw new CheckinException('outside_window', "Check-in belum dibuka. Check-in dibuka mulai pukul {$openTime} {$tzLabel} (30 menit sebelum sesi dimulai).");
            }

            if ($now->gt($window['checkin_end'])) {
                $closeTime = $window['checkin_end']->format('H:i');
                throw new CheckinException('outside_window', "Batas waktu absensi event telah berakhir pada pukul {$closeTime} {$tzLabel}. Check-in sudah ditutup.");
            }

            // Cek blokir komunitas
            $isBlocked = CommunityBlock::where('community_id', $community->id)
                ->where('user_id', $user->id)
                ->active()
                ->exists();

            if ($isBlocked) {
                throw new CheckinException('blocked', "Peserta telah diblokir dari komunitas {$community->name}.");
            }

            // Cek duplikasi attendance
            $existingAttendance = Attendance::where('participant_id', $p->id)->first();
            if ($existingAttendance) {
                $timeStr = $existingAttendance->check_in_at ? $existingAttendance->check_in_at->timezone($tz)->format('H:i') : '';
                throw new CheckinException(
                    'already_checked_in',
                    'Peserta sudah melakukan check-in' . ($timeStr ? " pada pukul {$timeStr} {$tzLabel}." : '.')
                );
            }

            // Catat attendance (method absensi event selalu manual)
            $attendance = new Attendance();
            $attendance->participant_id = $p->id;
            $attendance->marked_by = $actor->id;
            $attendance->check_in_at = $now;
            $attendance->method = 'manual';
            $attendance->save();

            $auditOldStatus = $p->status;
            $p->status = 'attended';
            $p->save();

            // Sinkronkan kursi peserta event (mengambil kursi kembali jika koreksi dari no_show)
            $event->syncParticipantsCount();

            // Poin event lewat PointsAwardService (10 verified, 5 unverified, tanpa syarat streak_enabled)
            $pointsAwarded = false;
            $pointsAmount = 0;
            $pointsHistory = $this->pointsAwardService->awardAttendance($p);

            if ($pointsHistory) {
                $pointsAwarded = true;
                $pointsAmount = (int) $pointsHistory->points;
                $user->refresh();
            }

            // Streak untuk event HANYA bila komunitas verified
            $isVerified = ($community->verification_status === 'verified');
            $sportCategory = !empty($event->sport_category) ? $event->sport_category : $community->sport_category;

            if ($isVerified) {
                $streak = $this->streakService->recordWeeklyAttendance($user, $sportCategory);
                $currentStreak = (int) $streak->current_streak;
            } else {
                $currentStreak = (int) $this->streakService->summary($user)['current_weeks'];
            }

            $eventParticipant = $p;

            return [
                'user' => $user,
                'participant' => $p,
                'attendance' => $attendance,
                'check_in_at' => $attendance->check_in_at,
                'check_in_at_formatted' => $now->format('H:i'),
                'points_awarded' => $pointsAwarded,
                'points_amount' => $pointsAmount,
                'current_streak' => $currentStreak,
                'total_points' => (int) $user->total_points,
                'method' => $attendance->method,
            ];
        });

        // Audit log SETELAH transaksi commit
        if (class_exists(AuditLogger::class) && $eventParticipant) {
            try {
                AuditLogger::record('attendance.event_checkin', $eventParticipant, ['status' => $auditOldStatus], ['status' => 'attended']);
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log attendance checkin: ' . $e->getMessage());
            }
        }

        return $result;
    }
}
