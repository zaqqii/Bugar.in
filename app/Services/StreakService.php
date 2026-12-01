<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Schedule;
use App\Models\Streak;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StreakService
{
    /**
     * Catat absensi kehadiran untuk streak global mingguan pengguna (RF-08).
     *
     * Catatan Konkurensi & Locking:
     * Method ini dipanggil di dalam transaksi database AttendanceService yang sudah
     * mengunci baris user ($user = User::where('id', ...)->lockForUpdate()->first()).
     * Urutan lock baku: User -> Schedule/Event -> Participant.
     * Method ini TIDAK menambahkan lock baru dan TIDAK menangkap exception
     * pelanggaran unique di dalam transaksi. Pemanggil WAJIB sudah mengunci baris user.
     *
     * Catatan Parameter:
     * Parameter $sportCategory dipertahankan demi kompatibilitas pemanggilan oleh
     * AttendanceService, namun TIDAK lagi dipakai sebagai kunci penyimpanan.
     * Seluruh streak disimpan pada SATU baris per user dengan sport_category = 'global'.
     *
     * Aturan Hitung:
     * - Minggu = Senin s.d. Minggu (Asia/Jakarta, config('app.timezone')).
     * - Jika baris 'global' belum ada, diinisialisasi dari riwayat kehadiran valid.
     * - last_week_start sama dengan minggu ini: tidak ada perubahan current_streak.
     * - last_week_start tepat satu minggu sebelumnya: current_streak naik 1.
     * - Lebih lama dari satu minggu sebelumnya: current_streak = 1, streak_started_at = awal minggu ini.
     * - longest_streak = max(longest_streak, current_streak).
     * - last_activity_date = tanggal kegiatan (Asia/Jakarta).
     * - Tidak ada penulisan ke points_histories atau users.total_points.
     *
     * @param User $user
     * @param string|null $sportCategory Dipertahankan demi kompatibilitas pemanggilan (diabaikan)
     * @return Streak
     */
    public function recordWeeklyAttendance(User $user, ?string $sportCategory = null): Streak
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::now($tz)->startOfDay();
        $currentWeekStart = $today->copy()->startOfWeek(Carbon::MONDAY);
        $previousWeekStart = $currentWeekStart->copy()->subWeek();

        $streak = Streak::where('user_id', $user->id)
            ->where('sport_category', 'global')
            ->first();

        if (! $streak) {
            // Inisialisasi dari riwayat kehadiran valid milik user
            $history = $this->calculateFromHistory($user, $today);

            $currentStreak = max(1, (int) $history['current_streak']);
            $longestStreak = max(1, (int) $history['longest_streak']);
            $startedAt = $history['streak_started_at'] ?? $currentWeekStart->toDateString();
            $lastActivity = $history['last_activity_date'] ?? $today->toDateString();

            $streak = new Streak();
            $streak->user_id = $user->id;
            $streak->sport_category = 'global';
            $streak->current_streak = $currentStreak;
            $streak->longest_streak = $longestStreak;
            $streak->streak_started_at = $startedAt;
            $streak->last_activity_date = $lastActivity;
            $streak->save();

            return $streak;
        }

        if (! $streak->last_activity_date) {
            $streak->current_streak = 1;
            $streak->streak_started_at = $currentWeekStart->toDateString();
        } else {
            $lastActivity = Carbon::parse($streak->last_activity_date, $tz)->startOfDay();
            $lastActivityWeekStart = $lastActivity->copy()->startOfWeek(Carbon::MONDAY);

            if ($lastActivityWeekStart->equalTo($currentWeekStart)) {
                // Di minggu yang sama -> current_streak tidak bertambah lagi
                if ($streak->current_streak < 1) {
                    $streak->current_streak = 1;
                }
            } elseif ($lastActivityWeekStart->equalTo($previousWeekStart)) {
                // Satu minggu sebelumnya -> current_streak bertambah 1
                $streak->current_streak += 1;
            } else {
                // Lebih lama dari satu minggu sebelumnya -> putus, kembali ke 1
                $streak->current_streak = 1;
                $streak->streak_started_at = $currentWeekStart->toDateString();
            }
        }

        $streak->longest_streak = max((int) $streak->longest_streak, (int) $streak->current_streak);
        $streak->last_activity_date = $today->toDateString();
        $streak->save();

        return $streak;
    }

    /**
     * Inisialisasi baris streak 'global' dari riwayat kehadiran valid milik user.
     * Idempoten: jika baris 'global' sudah ada, mengembalikan baris yang ada
     * tanpa menggandakan.
     *
     * @param User $user
     * @return Streak
     */
    public function initializeFromHistory(User $user): Streak
    {
        $streak = Streak::where('user_id', $user->id)
            ->where('sport_category', 'global')
            ->first();

        if ($streak) {
            return $streak;
        }

        $history = $this->calculateFromHistory($user);

        $streak = new Streak();
        $streak->user_id = $user->id;
        $streak->sport_category = 'global';
        $streak->current_streak = (int) $history['current_streak'];
        $streak->longest_streak = (int) $history['longest_streak'];
        $streak->streak_started_at = $history['streak_started_at'];
        $streak->last_activity_date = $history['last_activity_date'];
        $streak->save();

        return $streak;
    }

    /**
     * Hitung streak dari riwayat kehadiran valid milik user.
     * Method ini murni kalkulasi (read-only) dan TIDAK menulis ke database.
     *
     * Kriteria kehadiran valid:
     * 1. participants.status = 'attended'
     * 2. Jadwal: schedules.streak_enabled = true DAN communities.verification_status = 'verified'
     * 3. Event: communities.verification_status = 'verified'
     *
     * @param User $user
     * @param Carbon|null $now
     * @return array{current_streak: int, longest_streak: int, streak_started_at: string|null, last_activity_date: string|null, unique_weeks: array}
     */
    public function calculateFromHistory(User $user, ?Carbon $now = null): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');

        // Ambil waktu check_in_at dari jadwal yang valid
        $scheduleCheckins = DB::table('attendances')
            ->join('participants', 'attendances.participant_id', '=', 'participants.id')
            ->join('schedules', 'participants.participatable_id', '=', 'schedules.id')
            ->join('communities', 'schedules.community_id', '=', 'communities.id')
            ->where('participants.user_id', $user->id)
            ->where('participants.status', 'attended')
            ->whereIn('participants.participatable_type', [Schedule::class, 'App\Models\Schedule', 'schedule'])
            ->where('schedules.streak_enabled', true)
            ->where('communities.verification_status', 'verified')
            ->whereNotNull('attendances.check_in_at')
            ->pluck('attendances.check_in_at');

        // Ambil waktu check_in_at dari event yang valid
        $eventCheckins = DB::table('attendances')
            ->join('participants', 'attendances.participant_id', '=', 'participants.id')
            ->join('events', 'participants.participatable_id', '=', 'events.id')
            ->join('communities', 'events.community_id', '=', 'communities.id')
            ->where('participants.user_id', $user->id)
            ->where('participants.status', 'attended')
            ->whereIn('participants.participatable_type', [Event::class, 'App\Models\Event', 'event'])
            ->where('communities.verification_status', 'verified')
            ->whereNotNull('attendances.check_in_at')
            ->pluck('attendances.check_in_at');

        $allCheckins = $scheduleCheckins->concat($eventCheckins);

        if ($allCheckins->isEmpty()) {
            return [
                'current_streak' => 0,
                'longest_streak' => 0,
                'streak_started_at' => null,
                'last_activity_date' => null,
                'unique_weeks' => [],
            ];
        }

        // Kelompokkan menurut minggu Asia/Jakarta di PHP
        $weekMap = [];
        $latestCarbon = null;

        foreach ($allCheckins as $checkin) {
            $c = Carbon::parse($checkin)->setTimezone($tz);
            $w = $c->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $weekMap[$w] = true;

            if ($latestCarbon === null || $c->greaterThan($latestCarbon)) {
                $latestCarbon = $c;
            }
        }

        $uniqueWeeks = array_keys($weekMap);
        sort($uniqueWeeks);

        $longestRun = 0;
        $currentRun = 0;
        $currentRunStart = null;
        $prevWeek = null;

        foreach ($uniqueWeeks as $weekStr) {
            if ($prevWeek === null) {
                $currentRun = 1;
                $currentRunStart = $weekStr;
            } else {
                $expectedNext = Carbon::parse($prevWeek, $tz)->addWeek()->toDateString();
                if ($weekStr === $expectedNext) {
                    $currentRun++;
                } else {
                    $currentRun = 1;
                    $currentRunStart = $weekStr;
                }
            }

            if ($currentRun > $longestRun) {
                $longestRun = $currentRun;
            }

            $prevWeek = $weekStr;
        }

        return [
            'current_streak' => $currentRun,
            'longest_streak' => $longestRun,
            'streak_started_at' => $currentRunStart,
            'last_activity_date' => $latestCarbon ? $latestCarbon->toDateString() : null,
            'unique_weeks' => $uniqueWeeks,
        ];
    }

    /**
     * Membaca ringkasan streak pengguna untuk tampilan (read-only).
     * Jika baris 'global' belum ada, dihitung dari riwayat TANPA menulis ke database.
     *
     * Mengembalikan:
     * - current_weeks: streak yang MASIH HIDUP (0 bila minggu aktivitas terakhir > 1 minggu sebelum minggu ini)
     * - longest_weeks: rekor streak terpanjang
     * - this_week_done: boolean apakah minggu ini sudah ada kegiatan valid
     * - last_activity_date: tanggal kegiatan terakhir (Asia/Jakarta, string Y-m-d atau null)
     * - recent_weeks: daftar 8 minggu terakhir (week_start, has_activity, active, is_current)
     *
     * @param User $user
     * @return array
     */
    public function summary(User $user): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $currentWeekStart = $now->copy()->startOfWeek(Carbon::MONDAY);
        $previousWeekStart = $currentWeekStart->copy()->subWeek();

        $streak = Streak::where('user_id', $user->id)
            ->where('sport_category', 'global')
            ->first();

        // Riwayat kehadiran valid untuk strip 8 minggu
        $history = $this->calculateFromHistory($user, $now);
        $activeWeeks = $history['unique_weeks'];

        if ($streak) {
            $storedCurrent = (int) $streak->current_streak;
            $storedLongest = (int) $streak->longest_streak;
            $lastActivityDate = $streak->last_activity_date ? Carbon::parse($streak->last_activity_date, $tz)->toDateString() : null;

            if ($lastActivityDate) {
                $lastW = Carbon::parse($lastActivityDate, $tz)->startOfWeek(Carbon::MONDAY)->toDateString();
                if (! in_array($lastW, $activeWeeks, true)) {
                    $activeWeeks[] = $lastW;
                }
            }
        } else {
            // Hitung murni dari riwayat TANPA menulis ke database
            $storedCurrent = (int) $history['current_streak'];
            $storedLongest = (int) $history['longest_streak'];
            $lastActivityDate = $history['last_activity_date'];
        }

        $thisWeekDone = false;
        $currentWeeks = 0;

        if ($lastActivityDate) {
            $lastActWeekStart = Carbon::parse($lastActivityDate, $tz)->startOfWeek(Carbon::MONDAY);

            if ($lastActWeekStart->equalTo($currentWeekStart)) {
                $thisWeekDone = true;
                $currentWeeks = $storedCurrent;
            } elseif ($lastActWeekStart->equalTo($previousWeekStart)) {
                // Masih hidup dari minggu lalu (pekan ini belum selesai)
                $thisWeekDone = false;
                $currentWeeks = $storedCurrent;
            } else {
                // Lebih lama dari satu minggu lalu -> streak terputus (mati)
                $thisWeekDone = false;
                $currentWeeks = 0;
            }
        }

        $longestWeeks = $storedLongest;

        // Strip 8 minggu terakhir (dari 7 minggu lalu hingga minggu ini)
        $recentWeeks = [];
        for ($i = 7; $i >= 0; $i--) {
            $wStart = $currentWeekStart->copy()->subWeeks($i);
            $wEnd = $wStart->copy()->endOfWeek(Carbon::SUNDAY);
            $wDate = $wStart->toDateString();
            $hasActivity = in_array($wDate, $activeWeeks, true);
            $label = ($wStart->month === $wEnd->month)
                ? ($wStart->format('d') . '-' . $wEnd->format('d M'))
                : ($wStart->format('d M') . ' - ' . $wEnd->format('d M'));

            $recentWeeks[] = [
                'week_start' => $wDate,
                'start_date' => $wDate,
                'label' => $label,
                'has_activity' => $hasActivity,
                'active' => $hasActivity,
                'is_current' => ($i === 0),
            ];
        }

        return [
            'current' => $currentWeeks,
            'longest' => $longestWeeks,
            'current_weeks' => $currentWeeks,
            'longest_weeks' => $longestWeeks,
            'this_week_done' => $thisWeekDone,
            'last_activity_date' => $lastActivityDate,
            'recent_weeks' => $recentWeeks,
            'weeks' => $recentWeeks,
        ];
    }
}
