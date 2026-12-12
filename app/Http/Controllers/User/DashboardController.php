<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\Event;
use App\Models\Participant;
use App\Models\PointsHistory;
use App\Models\Schedule;
use App\Models\Streak;

use App\Models\User;
use App\Models\UserAnnouncement;
use App\Services\ActivityOverlapService;
use App\Services\CheckinTokenService;
use App\Services\LeaderboardService;
use App\Services\StreakService;
use App\Services\UserLevelService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(
        protected ActivityOverlapService $activityOverlapService
    ) {}
    /**
     * Tampilkan halaman utama dashboard user.
     * Menggunakan data asli dari database sesuai kaidah MVC standard.
     */
    public function followCommunity(Community $community)
    {
        $user = Auth::user();

        if (! $user) {
            abort(403);
        }

        if (! $community->is_active) {
            return back()->with('error', 'Komunitas ini sedang tidak aktif.');
        }

        DB::transaction(function () use ($community, $user) {
            $lockedCommunity = Community::where('id', $community->id)->lockForUpdate()->firstOrFail();
            $lockedCommunity->followers()->syncWithoutDetaching([$user->id]);
            $lockedCommunity->syncFollowersCount();
        });

        return back()->with('success', 'Berhasil mengikuti komunitas.');
    }

    public function unfollowCommunity(Community $community)
    {
        $user = Auth::user();

        if (! $user) {
            abort(403);
        }

        DB::transaction(function () use ($community, $user) {
            $lockedCommunity = Community::where('id', $community->id)->lockForUpdate()->firstOrFail();
            $lockedCommunity->followers()->detach($user->id);
            $lockedCommunity->syncFollowersCount();
        });

        return back()->with('success', 'Anda batal mengikuti komunitas.');
    }

    public function joinSchedule(Schedule $schedule)
    {
        $user = Auth::user();

        if (! $user) {
            abort(403);
        }

        if (! $user instanceof User) {
            $user = User::find(Auth::id());
        }

        return DB::transaction(function () use ($schedule, $user) {
            // 0. Kunci baris user terlebih dahulu untuk menserialkan join paralel oleh user yang sama
            /** @var User $lockedUser */
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
            $currentUser = $lockedUser ?? $user;

            /** @var Schedule $lockedSchedule */
            $lockedSchedule = Schedule::where('id', $schedule->id)->lockForUpdate()->firstOrFail();

            // 1. Cek apakah jadwal aktif atau dibatalkan atau sudah selesai
            if (! $lockedSchedule->is_active || $lockedSchedule->isCancelled() || in_array($lockedSchedule->status, ['cancelled', 'completed'], true)) {
                return back()->with('error', 'Sesi latihan ini tidak dibuka untuk pendaftaran atau sudah dibatalkan.');
            }

            // 2. Cek apakah jadwal sudah dimulai
            if ($lockedSchedule->isStarted()) {
                return back()->with('error', 'Sesi latihan ini sudah dimulai atau telah selesai.');
            }

            // 3. Cek komunitas aktif
            if (! $lockedSchedule->community || ! $lockedSchedule->community->is_active) {
                return back()->with('error', 'Komunitas penyelenggara sesi ini sedang tidak aktif.');
            }

            // 4. Cek apakah user terkena join_blocked_until
            if ($currentUser->isJoinBlocked()) {
                $until = $currentUser->join_blocked_until->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y, H:i');
                return back()->with('error', "Pendaftaran jadwal untuk akun Anda sedang dibatasi hingga {$until} WIB karena akumulasi ketidakhadiran (no-show).");
            }

            // 5. Cek apakah user diblokir oleh komunitas ini
            $activeBlock = CommunityBlock::where('community_id', $lockedSchedule->community_id)
                ->where('user_id', $currentUser->id)
                ->active()
                ->first();
            if ($activeBlock) {
                return back()->with('error', $activeBlock->blockRejectionMessage());
            }

            // 6. Cek apakah sudah terdaftar aktif
            $existing = Participant::where('user_id', $currentUser->id)
                ->where('participatable_type', Schedule::class)
                ->where('participatable_id', $lockedSchedule->id)
                ->lockForUpdate()
                ->first();

            if ($existing && in_array($existing->status, Participant::SEAT_STATUSES, true)) {
                return back()->with('info', 'Kamu sudah terdaftar di sesi latihan ini.');
            }

            // 7. Cek batas maksimal pendaftaran jadwal aktif mendatang (max_active_bookings)
            $maxActiveBookings = (int) config('schedules.max_active_bookings', 3);
            $todayStr = Carbon::now(config('app.timezone', 'Asia/Jakarta'))->toDateString();
            $activeBookingsCount = Participant::where('user_id', $currentUser->id)
                ->where('participatable_type', Schedule::class)
                ->where('status', 'registered')
                ->whereHasMorph('participatable', [Schedule::class], function ($q) use ($todayStr) {
                    $q->whereDate('date', '>=', $todayStr)
                      ->whereNull('cancelled_at')
                      ->where('status', '!=', 'cancelled');
                })
                ->count();

            if ($activeBookingsCount >= $maxActiveBookings) {
                return back()->with('error', "Kamu telah mencapai batas maksimal ({$maxActiveBookings}) pendaftaran jadwal aktif mendatang.");
            }

            // 8. Cek kuota / kapasitas: kegiatan penuh DITOLAK
            if ($lockedSchedule->isFull()) {
                return back()->with('error', 'Mohon maaf, kuota peserta untuk sesi latihan ini sudah penuh.');
            }

            // 9. Cek bentrok waktu dengan kegiatan lain (jadwal atau event)
            $conflict = $this->activityOverlapService->userConflict(
                $currentUser,
                $lockedSchedule->startsAt(),
                $lockedSchedule->endsAt(),
                $lockedSchedule
            );

            if ($conflict) {
                return back()->with('error', "Waktu kegiatan ini bertabrakan dengan \"{$conflict['judul']}\" ({$conflict['jenis']}) pada {$conflict['tanggal']} pukul {$conflict['mulai']}-{$conflict['selesai']} {$conflict['zona']}.");
            }

            // 10. Simpan atau perbarui pendaftaran
            if ($existing) {
                $existing->update([
                    'status'        => 'registered',
                    'registered_at' => now(),
                    'cancelled_at'  => null,
                ]);
            } else {
                Participant::create([
                    'user_id'             => $currentUser->id,
                    'participatable_type' => Schedule::class,
                    'participatable_id'   => $lockedSchedule->id,
                    'status'              => 'registered',
                    'registered_at'       => now(),
                ]);
            }

            // 11. Sinkronkan status jadwal
            $lockedSchedule->syncStatus();

            return back()->with('success', 'Selamat! Kamu berhasil bergabung dengan sesi latihan ini.');
        });
    }

    public function joinEvent(Event $event)
    {
        $user = Auth::user();

        if (! $user) {
            abort(403);
        }

        if (! $user instanceof User) {
            $user = User::find(Auth::id());
        }

        try {
            return DB::transaction(function () use ($event, $user) {
            // 0. Kunci baris user terlebih dahulu untuk menserialkan join paralel oleh user yang sama
            /** @var User $lockedUser */
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
            $currentUser = $lockedUser ?? $user;

            /** @var Event $lockedEvent */
            $lockedEvent = Event::where('id', $event->id)->lockForUpdate()->firstOrFail();

            // 1. Tolak jika status bukan published
            if ($lockedEvent->status !== 'published') {
                return back()->with('error', 'Pendaftaran untuk event ini tidak dibuka (status event: ' . ($lockedEvent->status) . ').');
            }

            // 2. Tolak jika event sedang tidak aktif
            if (! $lockedEvent->is_active) {
                return back()->with('error', 'Event ini sedang tidak aktif atau tidak dibuka untuk pendaftaran.');
            }

            // 3. Tolak jika event sudah berakhir
            if ($lockedEvent->isFinished()) {
                return back()->with('error', 'Event ini sudah berakhir.');
            }

            // 4. Tolak jika di luar jendela registration_open_at / registration_close_at (null-safe)
            $now = now();
            if ($lockedEvent->registration_open_at && $now->lt($lockedEvent->registration_open_at)) {
                return back()->with('error', 'Pendaftaran belum dibuka (dibuka pada ' . $lockedEvent->registration_open_at->translatedFormat('d M Y, H:i') . ').');
            }

            if ($lockedEvent->registration_close_at) {
                $closeAt = $lockedEvent->registration_close_at->copy()->endOfDay();
                if ($now->gt($closeAt)) {
                    return back()->with('error', 'Pendaftaran untuk event ini sudah ditutup pada ' . $lockedEvent->registration_close_at->translatedFormat('d M Y') . '.');
                }
            }

            // 5. Cek komunitas aktif
            if (! $lockedEvent->community || ! $lockedEvent->community->is_active) {
                return back()->with('error', 'Komunitas penyelenggara event ini sedang tidak aktif.');
            }

            // 6. Cek apakah user terkena join_blocked_until
            if ($currentUser->isJoinBlocked()) {
                $until = $currentUser->joinBlockedUntilFormatted() ?? $currentUser->join_blocked_until->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y, H:i');
                return back()->with('error', "Pendaftaran event untuk akun Anda sedang dibatasi hingga {$until} WIB karena akumulasi ketidakhadiran (no-show).");
            }

            // 7. Cek apakah user diblokir oleh komunitas ini
            $activeBlock = CommunityBlock::where('community_id', $lockedEvent->community_id)
                ->where('user_id', $currentUser->id)
                ->active()
                ->first();
            if ($activeBlock) {
                return back()->with('error', $activeBlock->blockRejectionMessage());
            }

            // 8. Cek apakah sudah terdaftar aktif
            $existing = Participant::where('user_id', $currentUser->id)
                ->where('participatable_type', Event::class)
                ->where('participatable_id', $lockedEvent->id)
                ->lockForUpdate()
                ->first();

            if ($existing && in_array($existing->status, array_merge(Participant::SEAT_STATUSES, ['waiting_list']), true)) {
                $label = $existing->statusLabel();
                return back()->with('info', "Kamu sudah terdaftar di event ini. Status saat ini: {$label}.");
            }

            // 9. Cek bentrok waktu dengan kegiatan lain (jadwal atau event)
            $eventStart = $lockedEvent->startsAt();
            $eventEnd   = $lockedEvent->overlapEndsAt();
            if ($eventStart && $eventEnd) {
                $conflict = $this->activityOverlapService->userConflict(
                    $currentUser,
                    $eventStart,
                    $eventEnd,
                    $lockedEvent
                );

                if ($conflict) {
                    return back()->with('error', "Waktu kegiatan ini bertabrakan dengan \"{$conflict['judul']}\" ({$conflict['jenis']}) pada {$conflict['tanggal']} pukul {$conflict['mulai']}-{$conflict['selesai']} {$conflict['zona']}.");
                }
            }

            // 9b. Lepaskan slot peserta waiting_payment yang sudah melewati tenggat pembayaran atau SLA 24 jam
            $paymentService = app(\App\Services\PaymentService::class);
            $paymentService->expireOverdueForEvent($lockedEvent);

            // 10. Cek kuota / kapasitas: kegiatan penuh DITOLAK (tidak ada waiting_list di MVP)
            if ($lockedEvent->isFull()) {
                $hasWaitingPayment = $lockedEvent->participants()
                    ->where('status', 'waiting_payment')
                    ->exists();
                $fullMessage = $hasWaitingPayment
                    ? 'Semua slot saat ini sedang ditahan oleh peserta yang menunggu pembayaran. Silakan cek kembali nanti.'
                    : 'Slot sudah terpenuhi.';

                return back()->with('error', $fullMessage);
            }

            // 11. Tentukan status baru (hanya waiting_payment atau registered)
            $newStatus = (float) $lockedEvent->registration_fee > 0 ? 'waiting_payment' : 'registered';

            // 12. Simpan / Perbarui pendaftaran
            if ($existing) {
                $existing->update([
                    'status'        => $newStatus,
                    'registered_at' => now(),
                    'cancelled_at'  => null,
                ]);
                $participant = $existing;
            } else {
                $participant = Participant::create([
                    'user_id'              => $currentUser->id,
                    'participatable_type'  => Event::class,
                    'participatable_id'    => $lockedEvent->id,
                    'status'               => $newStatus,
                    'registered_at'        => now(),
                ]);
            }

            // 13. Sinkronkan counter participants_count langsung dari hasil hitung riil kursi
            $lockedEvent->syncParticipantsCount();

            if ($newStatus === 'waiting_payment') {
                $paymentService->forParticipant($participant);

                $fee = 'Rp ' . number_format($lockedEvent->registration_fee, 0, ',', '.');
                return back()->with('success', "Pendaftaran event berhasil! Silakan selesaikan pembayaran sebesar {$fee} kepada penyelenggara. Status: Menunggu Pembayaran.");
            } else {
                return back()->with('success', 'Selamat! Pendaftaran event berhasil. Kamu telah terdaftar resmi sebagai peserta.');
            }
        });
        } catch (\Illuminate\Validation\ValidationException $e) {
            $message = collect($e->errors())->flatten()->first()
                ?: 'Pembayaran event belum dapat diproses.';

            return back()->with('error', $message);
        }
    }

    public function cancelParticipation(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            abort(403);
        }

        $type = $request->input('type'); // 'schedule' or 'event'
        $id   = $request->input('id');

        $morphType = $type === 'event' ? Event::class : Schedule::class;

        // 1. Baca participant tanpa lock terlebih dahulu untuk memvalidasi keberadaan target kegiatan
        $unlockedParticipant = Participant::where('user_id', $user->id)
            ->where('participatable_type', $morphType)
            ->where('participatable_id', $id)
            ->whereIn('status', Participant::CANCELLABLE_STATUSES)
            ->first();

        if (! $unlockedParticipant) {
            return back()->with('info', 'Tidak ada pendaftaran aktif yang dapat dibatalkan.');
        }

        return DB::transaction(function () use ($user, $morphType, $id, $type, $unlockedParticipant) {
            // 2. Kunci baris user terlebih dahulu (urutan lock baku #1)
            /** @var User $lockedUser */
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();

            // 3. Kunci baris kegiatan (urutan lock baku #2)
            $lockedActivity = null;
            if ($morphType === Schedule::class || $type === 'schedule') {
                $lockedActivity = Schedule::where('id', $id)->lockForUpdate()->first();
                if ($lockedActivity) {
                    $deadlineHours = (int) config('schedules.cancel_deadline_hours', 2);
                    $nowTz = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
                    if ($lockedActivity->startsAt()->isPast() || $nowTz->diffInMinutes($lockedActivity->startsAt(), false) < ($deadlineHours * 60)) {
                        return back()->with('error', "Pembatalan jadwal hanya dapat dilakukan paling lambat {$deadlineHours} jam sebelum sesi dimulai.");
                    }
                }
            } elseif ($morphType === Event::class || $type === 'event') {
                $lockedActivity = Event::where('id', $id)->lockForUpdate()->first();
            }

            // 4. Ambil ulang baris participant dengan lock (urutan lock baku #3)
            $participant = Participant::where('id', $unlockedParticipant->id)
                ->where('user_id', $user->id)
                ->whereIn('status', Participant::CANCELLABLE_STATUSES)
                ->lockForUpdate()
                ->first();

            if (! $participant) {
                return back()->with('info', 'Tidak ada pendaftaran aktif yang dapat dibatalkan.');
            }

            // 5. Ubah status menjadi cancelled
            $participant->update([
                'status'       => 'cancelled',
                'cancelled_at' => now(),
            ]);

            // 6. Hitung ulang counter kursi event atau sinkronkan status jadwal
            if ($lockedActivity instanceof Event) {
                $lockedActivity->syncParticipantsCount();
            } elseif ($lockedActivity instanceof Schedule) {
                $lockedActivity->syncStatus();
            }

            return back()->with('success', 'Pendaftaran berhasil dibatalkan.');
        });
    }

    public function readAnnouncement(UserAnnouncement $announcement)
    {
        abort_unless((int) $announcement->user_id === (int) Auth::id(), 404);

        $announcement->update(['read_at' => now()]);

        return back();
    }

    public function redeemReward($rewardId)
    {
        $user = Auth::user();

        if (! $user) {
            abort(403);
        }

        return back()->with('info', 'Fitur penukaran reward sedang dalam tahap pengembangan.');
    }


    /**
     * Dapatkan token QR check-in untuk sesi jadwal hari ini.
     * Hanya berlaku bagi peserta terdaftar dalam jendela waktu check-in.
     */
    public function getCheckinToken(Request $request, Schedule $schedule, CheckinTokenService $tokenService)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['error' => 'unauthorized', 'message' => 'Silakan login terlebih dahulu.'], 401);
        }

        $participant = Participant::where('user_id', $user->id)
            ->where('participatable_type', Schedule::class)
            ->where('participatable_id', $schedule->id)
            ->first();

        if (!$participant) {
            return response()->json([
                'error' => 'not_registered',
                'message' => 'Anda belum terdaftar pada sesi jadwal ini.'
            ], 403);
        }

        if ($participant->status === 'attended') {
            return response()->json([
                'error' => 'already_checked_in',
                'message' => 'Anda sudah melakukan check-in untuk sesi ini.'
            ], 400);
        }

        if ($participant->status !== 'registered') {
            return response()->json([
                'error' => 'not_registered',
                'message' => "Status pendaftaran Anda adalah '{$participant->statusLabel()}'. Hanya peserta terdaftar yang dapat check-in."
            ], 400);
        }

        if (!$schedule->streak_enabled) {
            return response()->json([
                'error' => 'streak_disabled',
                'message' => 'Sesi jadwal ini tidak mengaktifkan fitur streak dan presensi QR.'
            ], 400);
        }

        $schedule->loadMissing('community');
        if (data_get($schedule, 'community.verification_status') !== 'verified') {
            return response()->json([
                'error' => 'community_not_verified',
                'message' => 'QR streak tidak tersedia untuk jadwal ini'
            ], 403);
        }

        if ($schedule->isCancelled() || !$schedule->is_active) {
            return response()->json([
                'error' => 'session_cancelled',
                'message' => 'Sesi jadwal ini telah dibatalkan atau tidak aktif.'
            ], 400);
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $scheduleDateStr = $schedule->date instanceof Carbon ? $schedule->date->format('Y-m-d') : (string) $schedule->date;

        if ($scheduleDateStr !== $now->toDateString()) {
            return response()->json([
                'error' => 'outside_window',
                'message' => 'QR Check-in hanya dapat dibuat pada hari sesi berlangsung.'
            ], 400);
        }

        $windowBeforeMinutes = (int) config('schedules.checkin_window_before_minutes', 30);
        $windowStart = $schedule->startsAt()->subMinutes($windowBeforeMinutes);
        $windowEnd = $schedule->endsAt();

        if ($now->lt($windowStart)) {
            $openTime = $windowStart->format('H:i');
            return response()->json([
                'error' => 'outside_window',
                'message' => "QR Check-in dibuka mulai pukul {$openTime} WIB (30 menit sebelum sesi).",
                'opens_at' => $openTime,
            ], 400);
        }

        if ($now->gt($windowEnd)) {
            return response()->json([
                'error' => 'outside_window',
                'message' => 'Sesi jadwal telah berakhir. Check-in sudah ditutup.'
            ], 400);
        }

        if (Attendance::where('participant_id', $participant->id)->exists()) {
            return response()->json([
                'error' => 'already_checked_in',
                'message' => 'Anda sudah melakukan check-in untuk sesi ini.'
            ], 400);
        }

        try {
            $tokenData = $tokenService->issue($participant);
        } catch (\DomainException $e) {
            return response()->json([
                'error' => 'streak_qr_unavailable',
                'message' => $e->getMessage(),
            ], 403);
        }

        return response()->json($tokenData);
    }

    /**
     * Cek status kehadiran check-in peserta pada sesi jadwal.
     */
    public function getCheckinStatus(Request $request, Schedule $schedule)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['checked_in' => false, 'error' => 'unauthorized'], 401);
        }

        $participant = Participant::where('user_id', $user->id)
            ->where('participatable_type', Schedule::class)
            ->where('participatable_id', $schedule->id)
            ->first();

        if (!$participant) {
            return response()->json(['checked_in' => false, 'error' => 'not_registered'], 404);
        }

        $attendance = Attendance::where('participant_id', $participant->id)->first();
        $isCheckedIn = ($attendance !== null) || ($participant->status === 'attended');

        if ($isCheckedIn) {
            $tz = config('app.timezone', 'Asia/Jakarta');
            $timeFormatted = $attendance && $attendance->check_in_at
                ? $attendance->check_in_at->timezone($tz)->format('H:i')
                : $participant->updated_at->timezone($tz)->format('H:i');

            $pointHistory = PointsHistory::where('user_id', $user->id)
                ->where('pointable_type', Schedule::class)
                ->where('pointable_id', $schedule->id)
                ->first();

            $pointsAwarded = ($pointHistory !== null);
            $pointsAmount = $pointHistory ? (int) $pointHistory->points : 0;

            $streak = $user->streaks()
                ->where('sport_category', 'global')
                ->first();
            $currentStreak = $streak ? (int) $streak->current_streak : 0;

            return response()->json([
                'checked_in' => true,
                'checked_in_at' => $timeFormatted,
                'points_awarded' => $pointsAwarded,
                'points_amount' => $pointsAmount,
                'current_streak' => $currentStreak,
            ]);
        }

        return response()->json([
            'checked_in' => false,
            'checked_in_at' => null,
            'points_awarded' => false,
            'current_streak' => 0,
        ]);
    }

    public function index(Request $request, UserLevelService $levelService, StreakService $streakService, LeaderboardService $leaderboardService)
    {
        $user = Auth::user();

        // Data Asli Komunitas dari Database (mengambil seluruh komunitas yang aktif)
        $communities = Community::where('is_active', true)
            ->with(['owner', 'schedules' => fn($q) => $q->where('is_active', true)->whereNotIn('status', ['cancelled', 'completed']), 'events' => fn($q) => $q->active()])
            ->withCount(['members', 'schedules' => fn($q) => $q->where('is_active', true)->whereNotIn('status', ['cancelled', 'completed']), 'events' => fn($q) => $q->active(), 'followers'])
            ->latest()
            ->get();

        // Komunitas Terbaik (diurutkan berdasarkan status verifikasi dan anggota terbanyak)
        $topCommunities = $communities->sortBy([
            fn($a, $b) => ($b->verification_status === 'verified' ? 1 : 0) <=> ($a->verification_status === 'verified' ? 1 : 0),
            fn($a, $b) => ($b->members_count ?? 0) <=> ($a->members_count ?? 0),
            fn($a, $b) => ($b->followers_count ?? 0) <=> ($a->followers_count ?? 0),
        ])->take(3)->values();

        $joinedEventIds = ($user instanceof User)
            ? Participant::where('user_id', $user->id)
                ->where('participatable_type', Event::class)
                ->whereIn('status', ['registered', 'waiting_payment', 'waiting_list', 'attended'])
                ->pluck('participatable_id')
                ->all()
            : [];

        // Data Asli Event Mendatang dari Database (Hanya yang belum berakhir, ATAU seluruh event yang diikuti user)
        $events = Event::where('is_active', true)
            ->where(function ($query) use ($joinedEventIds) {
                $query->where(function ($q) {
                    $q->active()->notFinished();
                });
                if (!empty($joinedEventIds)) {
                    $query->orWhereIn('id', $joinedEventIds);
                }
            })
            ->with('community')
            ->withCount(['participants' => fn($q) => $q->whereIn('status', ['registered', 'waiting_payment', 'attended'])])
            ->orderBy('event_date', 'asc')
            ->get();

        $todayStr = Carbon::now(config('app.timezone', 'Asia/Jakarta'))->toDateString();

        // Jadwal yang diikuti user (status registered atau attended)
        $joinedScheduleIds = ($user instanceof User)
            ? Participant::where('user_id', $user->id)
                ->where('participatable_type', Schedule::class)
                ->whereIn('status', ['registered', 'attended'])
                ->pluck('participatable_id')
                ->all()
            : [];

        // Data Asli Jadwal Kegiatan Rutin dari Database:
        // Jadwal aktif & valid mendatang, ATAU seluruh jadwal yang diikuti user (termasuk riwayat selesai)
        $schedules = Schedule::query()
            ->where(function ($query) use ($todayStr, $joinedScheduleIds) {
                $query->where(function ($q) use ($todayStr) {
                    $q->where('is_active', true)
                      ->whereNull('cancelled_at')
                      ->whereNotIn('status', ['cancelled', 'completed'])
                      ->whereDate('date', '>=', $todayStr);
                });
                if (!empty($joinedScheduleIds)) {
                    $query->orWhereIn('id', $joinedScheduleIds);
                }
            })
            ->with('community')
            ->orderBy('date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        // Partisipasi aktif user (jadwal & event) untuk tombol status & pembayaran
        $userParticipants = ($user instanceof User)
            ? Participant::where('user_id', $user->id)
                ->whereIn('status', ['waiting_list', 'waiting_payment', 'registered', 'attended'])
                ->with(['participatable.community', 'payments' => fn($q) => $q->latest()])
                ->get()
                ->keyBy(fn($p) => $p->participatable_type . '-' . $p->participatable_id)
            : collect();

        $participantStatusLabels = [
            'registered' => 'Sudah Ikut',
            'attended' => 'Hadir',
            'waiting_list' => 'Waiting List',
            'waiting_payment' => 'Menunggu Pembayaran',
        ];

        $paymentStatusLabels = [
            'awaiting_proof' => 'Menunggu Pembayaran',
            'proof_uploaded' => 'Menunggu Verifikasi',
            'approved' => 'Lunas',
            'rejected' => 'Pembayaran Ditolak',
            'expired' => 'Kedaluwarsa',
        ];

        $timezoneLabels = [
            'Asia/Jakarta' => 'WIB',
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
        ];

        // Agenda kalender menggabungkan event bertanggal dan latihan bertanggal.
        $agendaItems = $events->map(function (Event $event) use ($userParticipants, $participantStatusLabels, $paymentStatusLabels, $timezoneLabels) {
            $participant = $userParticipants->get(Event::class . '-' . $event->id);
            $latestPayment = $participant?->payments?->first();
            $fee = (int) ($event->registration_fee ?? 0);
            $isPaid = $fee > 0;
            $filled = (int) ($event->participants_count ?? $event->activeParticipantsCount());
            $remaining = $event->capacity !== null ? max(0, (int) $event->capacity - $filled) : null;
            $tz = method_exists($event, 'timezoneName') ? $event->timezoneName() : config('app.timezone', 'Asia/Jakarta');

            $paymentStatus = $latestPayment?->status;
            $paymentStatusLabel = null;
            if ($isPaid && $participant) {
                if ($paymentStatus && isset($paymentStatusLabels[$paymentStatus])) {
                    $paymentStatusLabel = $paymentStatusLabels[$paymentStatus];
                } elseif ($participant->status === 'waiting_payment') {
                    $paymentStatusLabel = 'Menunggu Pembayaran';
                } elseif (in_array($participant->status, ['registered', 'attended'], true)) {
                    $paymentStatusLabel = 'Lunas';
                }
            }

            return [
                'id' => 'event-' . $event->id,
                'raw_id' => $event->id,
                'kind' => 'event',
                'type' => $event->type,
                'title' => $event->title,
                'description' => $event->description,
                'community' => $event->community?->name ?? 'Komunitas',
                'community_id' => $event->community_id,
                'community_url' => $event->community_id ? route('user.communities.show', $event->community_id) : null,
                'sport' => $event->community?->sport_category ?? 'olahraga',
                'location' => $event->location,
                'maps_url' => $event->maps_url,
                'date' => $event->event_date ? Carbon::parse($event->event_date)->format('Y-m-d') : null,
                'date_formatted' => $event->event_date ? Carbon::parse($event->event_date)->locale('id')->isoFormat('dddd, D MMMM Y') : null,
                'day' => null,
                'start' => $event->start_time ? substr($event->start_time, 0, 5) : null,
                'end' => $event->end_time ? substr($event->end_time, 0, 5) : null,
                'timezone' => $tz,
                'timezone_label' => $timezoneLabels[$tz] ?? 'WIB',
                'capacity' => $event->capacity,
                'filled' => $filled,
                'remaining' => $remaining,
                'is_full' => $event->isFull(),
                'registration_fee' => $fee,
                'is_paid' => $isPaid,
                'fee_formatted' => $isPaid ? 'Rp ' . number_format($fee, 0, ',', '.') : 'Gratis',
                'status' => $event->status,
                'is_finished' => $event->isFinished(),
                'is_registration_closed' => method_exists($event, 'isRegistrationClosed') ? $event->isRegistrationClosed() : false,
                'streak_enabled' => false,
                'is_joined' => $participant !== null,
                'participant_id' => $participant?->id,
                'participant_status' => $participant?->status,
                'participant_status_label' => $participant ? ($participantStatusLabels[$participant->status] ?? ucfirst($participant->status)) : null,
                'can_cancel' => $participant !== null && in_array($participant->status, Participant::CANCELLABLE_STATUSES, true),
                'payment_status' => $paymentStatus,
                'payment_status_label' => $paymentStatusLabel,
                'payment_url' => ($participant && $isPaid) ? route('user.payments.show', $participant->id) : null,
            ];
        });

        $agendaItems = $agendaItems->concat($schedules->map(function (Schedule $schedule) use ($userParticipants, $participantStatusLabels, $timezoneLabels) {
            $participant = $userParticipants->get(Schedule::class . '-' . $schedule->id);
            $tz = method_exists($schedule, 'timezoneName') ? $schedule->timezoneName() : config('app.timezone', 'Asia/Jakarta');

            return [
                'id' => 'schedule-' . $schedule->id,
                'raw_id' => $schedule->id,
                'kind' => 'schedule',
                'type' => 'latihan_rutin',
                'title' => $schedule->title,
                'level' => $schedule->level,
                'level_label' => $schedule->levelLabel(),
                'level_badge_class' => $schedule->levelBadgeClass(),
                'description' => $schedule->description,
                'community' => $schedule->community?->name ?? 'Komunitas',
                'community_id' => $schedule->community_id,
                'community_url' => $schedule->community_id ? route('user.communities.show', $schedule->community_id) : null,
                'sport' => $schedule->community?->sport_category ?? 'olahraga',
                'location' => $schedule->location,
                'maps_url' => $schedule->maps_url,
                'date' => $schedule->date ? $schedule->date->format('Y-m-d') : null,
                'date_formatted' => $schedule->date ? $schedule->date->locale('id')->isoFormat('dddd, D MMMM Y') : $schedule->dayLabel(),
                'day' => null,
                'start' => substr($schedule->start_time, 0, 5),
                'end' => substr($schedule->end_time, 0, 5),
                'timezone' => $tz,
                'timezone_label' => $timezoneLabels[$tz] ?? 'WIB',
                'capacity' => $schedule->capacity,
                'filled' => $schedule->activeParticipantsCount(),
                'remaining' => $schedule->remainingSlots(),
                'is_full' => $schedule->isFull(),
                'registration_fee' => 0,
                'is_paid' => false,
                'fee_formatted' => 'Gratis',
                'status' => $schedule->status,
                'is_finished' => $schedule->isFinished(),
                'is_cancelled' => $schedule->isCancelled(),
                'is_registration_closed' => false,
                'series_id' => $schedule->series_id,
                'is_recurring' => !empty($schedule->series_id),
                'streak_enabled' => (bool) $schedule->streak_enabled,
                'is_today' => $schedule->date ? $schedule->date->isToday() : false,
                'is_joined' => $participant !== null,
                'participant_id' => $participant?->id,
                'participant_status' => $participant?->status,
                'participant_status_label' => $participant ? ($participantStatusLabels[$participant->status] ?? ucfirst($participant->status)) : null,
                'can_cancel' => $participant !== null && in_array($participant->status, Participant::CANCELLABLE_STATUSES, true),
                'payment_status' => null,
                'payment_status_label' => null,
                'payment_url' => null,
            ];
        }))->values();

        $agendaItemsById = $agendaItems->keyBy('id');

        // Leaderboard per cabang olahraga berdasarkan jumlah kehadiran valid (RF-09).
        $leaderboard = $leaderboardService->build($user instanceof User ? $user : null);

        // Streak, poin, dan aktivitas user hanya memakai kehadiran yang diverifikasi.
        $userId = $user instanceof User ? $user->id : null;
        $verifiedActivitiesBaseQuery = $this->verifiedActivitiesQuery($userId);

        $verifiedAttendanceCount = (clone $verifiedActivitiesBaseQuery)->count();

        $verifiedActivities = (clone $verifiedActivitiesBaseQuery)
            ->with('participant.participatable.community')
            ->orderByRaw('COALESCE(check_in_at, attendances.created_at) DESC')
            ->limit(100)
            ->get()
            ->map(fn(Attendance $attendance) => $this->formatVerifiedActivity($attendance));

        $streakSummary = $user instanceof User
            ? $streakService->summary($user)
            : [
                'current_weeks' => 0,
                'longest_weeks' => 0,
                'this_week_done' => false,
                'last_activity_date' => null,
                'recent_weeks' => [],
            ];

        $streakRecords = $user instanceof User ? $user->streaks()->where('sport_category', 'global')->get() : collect();

        $streakStats = [
            'current' => (int) $streakSummary['current_weeks'],
            'longest' => (int) $streakSummary['longest_weeks'],
            'this_week_done' => (bool) $streakSummary['this_week_done'],
            'recent_weeks' => $streakSummary['recent_weeks'],
            'sessions' => $verifiedAttendanceCount,
            'sports' => 1,
        ];

        $weekStart = now()->startOfWeek()->toDateString();
        $weekEnd = now()->endOfWeek()->toDateString();
        $streakStats['active_days_this_week'] = $verifiedActivities
            ->pluck('date')
            ->filter(fn($date) => $date && $date >= $weekStart && $date <= $weekEnd)
            ->unique()
            ->count();
        $streakActivityDates = $verifiedActivities->pluck('date')->filter()->unique()->values();
        $weeklyStreakDays = collect(range(0, 6))->map(function (int $offset) use ($weekStart, $streakActivityDates) {
            $date = \Carbon\Carbon::parse($weekStart)->addDays($offset);

            return [
                'label' => ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'][$offset],
                'date' => $date->toDateString(),
                'completed' => $streakActivityDates->contains($date->toDateString()),
                'is_today' => $date->isToday(),
            ];
        });
        $streakMilestones = collect([7, 21, 30])->map(fn(int $target) => [
            'target' => $target,
            'progress' => min($streakStats['current'], $target),
            'percentage' => min(100, (int) round(($streakStats['current'] / $target) * 100)),
            'completed' => $streakStats['longest'] >= $target,
        ]);

        $pointsHistory = $user instanceof User
            ? $user->pointsHistories()->latest()->limit(7)->get()
            : collect();
        $pointsStats = $this->buildPointsStats($user instanceof User ? $user : null);
        $levelProgress = $user instanceof User ? $levelService->progress($user) : null;
        $announcements = $user instanceof User
            ? $user->userAnnouncements()
                ->whereIn('type', ['event_reminder', 'schedule_reminder'])
                ->latest()
                ->limit(6)
                ->get()
            : collect();

        // Data Keikutsertaan Komunitas User
        $userMemberships = $user instanceof User
            ? $user->communityMemberships()->with('community')->get()
            : collect();
        $followedCommunityIds = $user instanceof User
            ? $user->followedCommunities()->pluck('communities.id')->all()
            : [];

        $joinedActivitiesByCommunity = $userParticipants
            ->filter(fn($p) => $p->participatable !== null && $p->participatable->community_id !== null)
            ->groupBy(fn($p) => (int) $p->participatable->community_id)
            ->map(function ($items) use ($participantStatusLabels) {
                return $items->map(function ($p) use ($participantStatusLabels) {
                    $item = $p->participatable;
                    $isEvent = $item instanceof Event;
                    $rawDate = $isEvent ? $item->event_date : $item->date;
                    $dateCarbon = $rawDate ? Carbon::parse($rawDate) : null;
                    $start = $item->start_time ? substr($item->start_time, 0, 5) : null;
                    $end = $item->end_time ? substr($item->end_time, 0, 5) : null;

                    return [
                        'id' => $item->id,
                        'kind' => $isEvent ? 'Event' : 'Jadwal Latihan',
                        'title' => $item->title ?? ($isEvent ? 'Event Komunitas' : 'Sesi Latihan'),
                        'date_raw' => $dateCarbon ? $dateCarbon->format('Y-m-d') : '',
                        'date_formatted' => $dateCarbon
                            ? $dateCarbon->locale('id')->isoFormat('dddd, D MMMM Y')
                            : (!$isEvent && method_exists($item, 'dayLabel') ? $item->dayLabel() : '-'),
                        'time' => $start ? ($end ? "{$start} - {$end} WIB" : "{$start} WIB") : '-',
                        'location' => $item->location ?? '-',
                        'status_raw' => $p->status,
                        'status_label' => $participantStatusLabels[$p->status] ?? ucfirst($p->status),
                        'is_active_session' => method_exists($item, 'isFinished') ? !$item->isFinished() : true,
                    ];
                })->sortByDesc('date_raw')->values();
            });

        // Agregasi Statistik Asli
        $userCommunitiesCount = $userMemberships->count();
        $totalCommunitiesCount = $communities->count();
        $totalEventsCount = $events->count();
        $totalSchedulesCount = $schedules->count();

        // Ambil daftar kategori cabor unik dari database komunitas asli
        $sportCategories = $communities->pluck('sport_category')->filter()->unique()->values();

        // Ambil daftar kota unik dari database komunitas asli
        $cities = $communities->pluck('city')->filter()->unique()->values();

       $todayJoinedSchedule = null;
        if (!empty($joinedScheduleIds)) {
            $todayJoinedSchedule = Schedule::whereIn('id', $joinedScheduleIds)
                ->whereDate('date', $todayStr)
                ->where('is_active', true)
                ->whereNull('cancelled_at')
                ->whereNotIn('status', ['cancelled'])
                ->with('community')
                ->orderBy('start_time', 'asc')
                ->first();
        }

        $canShowStreakQr = (bool) (
            $todayJoinedSchedule
            && $todayJoinedSchedule->streak_enabled
            && data_get($todayJoinedSchedule, 'community.verification_status') === 'verified'
        );

        return view('user.dashboard', compact(
            'user',
            'communities',
            'events',
            'schedules',
            'todayJoinedSchedule',
            'canShowStreakQr',
            'agendaItems',
            'agendaItemsById',
            'leaderboard',
            'verifiedActivities',
            'streakRecords',
            'streakStats',
            'streakActivityDates',
            'weeklyStreakDays',
            'streakMilestones',
            'pointsHistory',
            'pointsStats',
            'levelProgress',
            'announcements',
            'userMemberships',
            'followedCommunityIds',
            'userCommunitiesCount',
            'totalCommunitiesCount',
            'totalEventsCount',
            'totalSchedulesCount',
            'sportCategories',
            'cities',
            'topCommunities',
            'userParticipants',
            'joinedScheduleIds',
            'joinedActivitiesByCommunity'
        ));
    }

    /**
     * Dapatkan data ketersediaan slot terkini dari suatu jadwal (JSON).
     */
    public function scheduleAvailability(Schedule $schedule)
    {
        if (!$schedule->is_active || $schedule->isCancelled()) {
            return response()->json([
                'message' => 'Jadwal tidak aktif atau sudah dibatalkan.',
            ], 404);
        }

        $registeredCount = $schedule->activeParticipantsCount();
        $remaining = $schedule->remainingSlots();

        return response()->json([
            'registered_count' => $registeredCount,
            'remaining' => $remaining,
            'capacity' => $schedule->capacity,
            'status' => $schedule->status,
            'is_full' => $schedule->capacity !== null && $registeredCount >= $schedule->capacity,
        ]);
    }

    /**
     * Halaman riwayat aktivitas terverifikasi lengkap dengan paginasi.
     */
    public function verifiedActivitiesHistory(Request $request)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $activities = $this->verifiedActivitiesQuery($user->id)
            ->with('participant.participatable.community')
            ->orderByRaw('COALESCE(check_in_at, attendances.created_at) DESC')
            ->paginate(10)
            ->withQueryString()
            ->through(fn(Attendance $attendance) => $this->formatVerifiedActivity($attendance));

        return view('user.history.activities', [
            'user' => $user,
            'activities' => $activities,
        ]);
    }

    /**
     * Halaman riwayat transaksi Gerak Poin lengkap dengan paginasi.
     */
    public function pointsHistoryIndex(Request $request)
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        $pointsHistories = $user->pointsHistories()
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $pointsStats = $this->buildPointsStats($user);

        return view('user.history.points', [
            'user' => $user,
            'pointsHistories' => $pointsHistories,
            'pointsStats' => $pointsStats,
        ]);
    }

    private function verifiedActivitiesQuery(?int $userId)
    {
        $attendanceForUser = $userId
            ? fn($query) => $query
                ->where('user_id', $userId)
                ->where('status', 'attended')
            : fn($query) => $query->whereRaw('0 = 1');

        $eligibleCommunity = fn($query) => $query->where('verification_status', 'verified')
            ->orWhere('followers_count', '>=', 10);
        $eligibleActivity = fn($query) => $query->whereHasMorph(
            'participatable',
            [Event::class, Schedule::class],
            fn($activityQuery) => $activityQuery->whereHas('community', $eligibleCommunity)
        );

        return Attendance::query()
            ->when($userId, fn($query) => $query
                ->whereHas('participant', $attendanceForUser)
                ->whereHas('participant', fn($query) => $attendanceForUser($query)->where($eligibleActivity)))
            ->when(!$userId, fn($query) => $query->whereRaw('0 = 1'));
    }

    private function formatVerifiedActivity(Attendance $attendance): array
    {
        $activity = $attendance->participant?->participatable;
        $checkedAt = $attendance->check_in_at ?? $attendance->created_at;

        return [
            'id' => $attendance->id,
            'date' => $checkedAt ? $checkedAt->format('Y-m-d') : null,
            'time' => $checkedAt ? $checkedAt->format('H:i') : null,
            'title' => $activity?->title ?? 'Sesi olahraga',
            'community' => $activity?->community?->name ?? 'Komunitas',
            'type' => $activity instanceof Event ? $activity->type : 'Latihan rutin',
            'method' => $attendance->method,
        ];
    }

    private function buildPointsStats(?User $user): array
    {
        return [
            'balance' => (int) ($user ? ($user->total_points ?? 0) : 0),
            'earned_this_month' => (int) ($user
                ? $user->pointsHistories()
                    ->where('points', '>', 0)
                    ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                    ->sum('points')
                : 0),
            'total_count' => (int) ($user ? $user->pointsHistories()->count() : 0),
        ];
    }
}
