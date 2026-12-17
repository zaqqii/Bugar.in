<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\CommunityMember;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\User;
use App\Services\UserLevelService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommunityController extends Controller
{
    /**
     * Tampilkan halaman Explore (komunitas, event, dan jadwal mendatang).
     */
    public function explore()
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::now($tz)->toDateString();
        $userId = auth()->id();

        $communities = Community::with([
                'schedules' => fn($q) => $q->where('is_active', true)
                    ->whereNull('cancelled_at')
                    ->whereNotIn('status', ['cancelled', 'completed'])
                    ->whereDate('date', '>=', $today)
                    ->orderBy('date')
                    ->orderBy('start_time'),
            ])
            ->withCount(['members' => fn($q) => $q->where('status', 'active')])
            ->where('is_active', true)
            ->paginate(6);

        $sportCategories = Community::where('is_active', true)
            ->pluck('sport_category')
            ->map(fn($item) => trim($item))
            ->unique(fn($item) => strtolower($item))
            ->values();

        $cities = Community::distinct()->pluck('city');

        $upcomingSchedules = Schedule::where('is_active', true)
            ->whereNull('cancelled_at')
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->whereDate('date', '>=', $today)
            ->with('community')
            ->orderBy('date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        $upcomingEvents = Event::where('is_active', true)
            ->active()
            ->notFinished()
            ->with('community')
            ->withCount(['participants' => fn($q) => $q->whereIn('status', Participant::SEAT_STATUSES)])
            ->orderBy('event_date', 'asc')
            ->get();

        $totalActiveSessions = $upcomingSchedules->count();

        $userParticipants = $userId
            ? Participant::where('user_id', $userId)
                ->whereIn('status', ['waiting_list', 'waiting_payment', 'registered', 'attended'])
                ->with(['payments' => fn($q) => $q->latest()])
                ->get()
                ->keyBy(fn($p) => $p->participatable_type . '-' . $p->participatable_id)
            : collect();

        $joinedScheduleIds = $userId
            ? $userParticipants
                ->filter(fn($p) => $p->participatable_type === Schedule::class && in_array($p->status, ['registered', 'attended'], true))
                ->pluck('participatable_id')
                ->all()
            : [];

        $activeMemberCommunityIds = $userId
            ? CommunityMember::where('user_id', $userId)
                ->where('status', 'active')
                ->pluck('community_id')
                ->all()
            : [];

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

        $eventActivities = $upcomingEvents->map(function (Event $event) use ($userParticipants, $participantStatusLabels, $paymentStatusLabels, $timezoneLabels) {
            $participant = $userParticipants->get(Event::class . '-' . $event->id);
            $latestPayment = $participant?->payments?->first();
            $fee = (int) ($event->registration_fee ?? 0);
            $isPaid = $fee > 0;
            $filled = (int) ($event->participants_count ?? $event->activeParticipantsCount());
            $remaining = $event->capacity !== null ? max(0, (int) $event->capacity - $filled) : null;
            $itemTz = method_exists($event, 'timezoneName') ? $event->timezoneName() : config('app.timezone', 'Asia/Jakarta');
            $tzLabel = $timezoneLabels[$itemTz] ?? 'WIB';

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

            $start = $event->start_time ? substr($event->start_time, 0, 5) : null;
            $end = $event->end_time ? substr($event->end_time, 0, 5) : null;

            return [
                'id' => 'event-' . $event->id,
                'raw_id' => $event->id,
                'kind' => 'event',
                'title' => $event->title,
                'description' => $event->description ?: 'Event olahraga terbuka untuk peserta.',
                'community' => $event->community?->name ?? 'Komunitas',
                'community_url' => $event->community_id ? route('user.communities.show', $event->community_id) : null,
                'sport' => ucfirst($event->community?->sport_category ?? 'Olahraga'),
                'date_sort' => $event->event_date ? Carbon::parse($event->event_date)->format('Y-m-d') : '9999-12-31',
                'date_formatted' => $event->event_date ? Carbon::parse($event->event_date)->locale('id')->isoFormat('dddd, D MMMM Y') : 'Mendatang',
                'time' => $start ? ($end ? "{$start} – {$end} {$tzLabel}" : "{$start} {$tzLabel}") : $tzLabel,
                'location' => $event->location ?: 'Lokasi belum ditentukan',
                'maps_url' => $event->maps_url,
                'capacity' => $event->capacity,
                'registeredCount' => $filled,
                'remaining' => $remaining,
                'isFull' => $event->isFull(),
                'isRegistrationClosed' => method_exists($event, 'isRegistrationClosed') ? $event->isRegistrationClosed() : false,
                'isPaid' => $isPaid,
                'feeFormatted' => $isPaid ? 'Rp ' . number_format($fee, 0, ',', '.') : 'Gratis',
                'isJoined' => $participant !== null,
                'participantStatusLabel' => $participant ? ($participantStatusLabels[$participant->status] ?? ucfirst($participant->status)) : null,
                'canCancel' => $participant !== null && in_array($participant->status, Participant::CANCELLABLE_STATUSES, true),
                'paymentStatusLabel' => $paymentStatusLabel,
                'paymentUrl' => ($participant && $isPaid) ? route('user.payments.show', $participant->id) : null,
                'joinUrl' => route('user.events.join', $event->id),
                'availabilityUrl' => null,
                'levelLabel' => null,
                'levelBadgeClass' => null,
                'streakEnabled' => false,
                'seriesId' => null,
            ];
        });

        $scheduleActivities = $upcomingSchedules->map(function (Schedule $schedule) use ($userParticipants, $participantStatusLabels, $timezoneLabels) {
            $participant = $userParticipants->get(Schedule::class . '-' . $schedule->id);
            $itemTz = method_exists($schedule, 'timezoneName') ? $schedule->timezoneName() : config('app.timezone', 'Asia/Jakarta');
            $tzLabel = $timezoneLabels[$itemTz] ?? 'WIB';

            return [
                'id' => 'schedule-' . $schedule->id,
                'raw_id' => $schedule->id,
                'kind' => 'schedule',
                'title' => $schedule->title,
                'description' => $schedule->description ?: 'Latihan bersama rekan komunitas olahraga.',
                'community' => $schedule->community?->name ?? 'Komunitas',
                'community_url' => $schedule->community_id ? route('user.communities.show', $schedule->community_id) : null,
                'sport' => ucfirst($schedule->community?->sport_category ?? 'Olahraga'),
                'date_sort' => $schedule->date ? $schedule->date->format('Y-m-d') : '9999-12-31',
                'date_formatted' => $schedule->date ? $schedule->date->locale('id')->isoFormat('dddd, D MMMM Y') : $schedule->dayLabel(),
                'time' => substr($schedule->start_time, 0, 5) . ' – ' . substr($schedule->end_time, 0, 5) . ' ' . $tzLabel,
                'location' => $schedule->location ?: 'Lokasi belum ditentukan',
                'maps_url' => $schedule->maps_url,
                'capacity' => $schedule->capacity,
                'registeredCount' => $schedule->activeParticipantsCount(),
                'remaining' => $schedule->remainingSlots(),
                'isFull' => $schedule->isFull(),
                'isRegistrationClosed' => false,
                'isPaid' => false,
                'feeFormatted' => 'Gratis',
                'isJoined' => $participant !== null,
                'participantStatusLabel' => $participant ? ($participantStatusLabels[$participant->status] ?? ucfirst($participant->status)) : null,
                'canCancel' => $participant !== null && in_array($participant->status, Participant::CANCELLABLE_STATUSES, true),
                'paymentStatusLabel' => null,
                'paymentUrl' => null,
                'joinUrl' => route('user.schedules.join', $schedule->id),
                'availabilityUrl' => route('user.schedules.availability', $schedule->id),
                'levelLabel' => $schedule->levelLabel(),
                'levelBadgeClass' => $schedule->levelBadgeClass(),
                'streakEnabled' => (bool) $schedule->streak_enabled,
                'seriesId' => $schedule->series_id,
            ];
        });

        $exploreActivities = $eventActivities
            ->concat($scheduleActivities)
            ->sortBy('date_sort')
            ->values();

        return view('user.explore', compact(
            'communities',
            'sportCategories',
            'cities',
            'totalActiveSessions',
            'joinedScheduleIds',
            'activeMemberCommunityIds',
            'exploreActivities'
        ));
    }

    /**
     * Tampilkan halaman detail komunitas.
     */
    public function show($id, UserLevelService $levelService)
    {
        $community = Community::where(function ($q) use ($id) {
                $q->where('id', $id)
                  ->orWhere('slug', $id);
            })
            ->with(['owner.streaks', 'schedules' => function ($q) {
                $today = Carbon::now(config('app.timezone', 'Asia/Jakarta'))->toDateString();
                $q->where('is_active', true)
                  ->whereNull('cancelled_at')
                  ->whereNotIn('status', ['cancelled', 'completed'])
                  ->whereDate('date', '>=', $today)
                  ->orderBy('date', 'asc')
                  ->orderBy('start_time', 'asc');
            }, 'events' => function ($q) {
                $q->where('is_active', true)
                  ->active()
                  ->notFinished()
                  ->orderBy('event_date', 'asc');
            }, 'members' => function ($q) {
                $q->where('status', 'active')->with('user.streaks');
            }])
            ->withCount([
                'members' => function ($q) {
                    $q->where('status', 'active');
                },
                'followers',
                'events as events_created_count',
                'events as events_executed_count' => function ($q) {
                    $q->whereHas('participants', fn($p) => $p->where('status', 'attended'));
                },
                'schedules as schedules_created_count',
                'schedules as schedules_executed_count' => function ($q) {
                    $q->whereHas('participants', fn($p) => $p->where('status', 'attended'));
                },
                'events as upcoming_events_count' => function ($q) {
                    $q->where('is_active', true)
                      ->active()
                      ->notFinished();
                },
            ])
            ->firstOrFail();

        $isInactive = ! (bool) $community->is_active;
        $isBlocked = auth()->check()
            ? (auth()->user()->isJoinBlocked() || $community->isUserBlockedOrBanned(auth()->user()))
            : false;

        $isMember = auth()->check()
            ? $community->members()->where('user_id', auth()->id())->where('status', 'active')->exists()
            : false;

        $isFollower = auth()->check()
            ? $community->followers()->where('user_id', auth()->id())->exists()
            : false;

        $similarCommunities = Community::where('id', '!=', $community->id)
            ->where('is_active', true)
            ->where(function ($q) use ($community) {
                $q->where('sport_category', $community->sport_category)
                  ->orWhere('city', $community->city);
            })
            ->take(2)
            ->get();

        if ($similarCommunities->isEmpty()) {
            $similarCommunities = Community::where('id', '!=', $community->id)
                ->where('is_active', true)
                ->take(2)
                ->get();
        }

        $joinedScheduleIds = auth()->check()
            ? \App\Models\Participant::where('user_id', auth()->id())
                ->where('participatable_type', \App\Models\Schedule::class)
                ->whereIn('status', ['registered', 'attended'])
                ->pluck('participatable_id')
                ->all()
            : [];

        $buildMemberInfo = static function (?User $u, string $roleLabel) use ($levelService): ?array {
            if (! $u) {
                return null;
            }
            $lvl = $levelService->levelFromPoints((int) ($u->total_points ?? 0));
            $globalStreak = $u->streaks->firstWhere('sport_category', 'global');
            $initials = collect(explode(' ', $u->name ?? 'M'))
                ->filter()
                ->map(fn ($w) => strtoupper(substr($w, 0, 1)))
                ->take(2)
                ->implode('') ?: 'M';

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone ?: '-',
                'role_label' => $roleLabel,
                'initials' => $initials,
                'level' => (int) ($lvl['level'] ?? 1),
                'level_name' => (string) ($lvl['name'] ?? 'Pemula'),
                'total_points' => (int) ($u->total_points ?? 0),
                'current_streak' => (int) ($globalStreak?->current_streak ?? 0),
                'longest_streak' => (int) ($globalStreak?->longest_streak ?? 0),
            ];
        };

        $memberProfiles = [];
        if ($community->owner) {
            $memberProfiles[$community->owner->id] = $buildMemberInfo($community->owner, 'Founder & Host');
        }
        foreach ($community->members as $m) {
            if ($m->user && ! isset($memberProfiles[$m->user->id])) {
                $memberProfiles[$m->user->id] = $buildMemberInfo($m->user, 'Anggota Aktif');
            }
        }

        return view('user.community-detail', compact(
            'community',
            'isMember',
            'isFollower',
            'isInactive',
            'isBlocked',
            'similarCommunities',
            'joinedScheduleIds',
            'memberProfiles'
        ));
    }

    public function join($id)
    {
        $user = auth()->user();

        if (! $user) {
            abort(403);
        }

        if (! $user instanceof User) {
            $user = User::find(auth()->id());
        }

        $community = Community::where(function ($q) use ($id) {
            $q->where('id', $id)
              ->orWhere('slug', $id);
        })->first();

        if (! $community || ! $community->is_active) {
            abort(404);
        }

        // 1. Cek apakah user terkena join_blocked_until
        if ($user->isJoinBlocked()) {
            $until = $user->joinBlockedUntilFormatted() ?? $user->join_blocked_until->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d F Y, H:i');
            return back()->with('error', "Pendaftaran bergabung komunitas untuk akun Anda sedang dibatasi hingga {$until} WIB karena akumulasi ketidakhadiran (no-show).");
        }

        // 2. Cek apakah user diblokir oleh komunitas ini (blokir aktif)
        $activeBlock = CommunityBlock::where('community_id', $community->id)
            ->where('user_id', $user->id)
            ->active()
            ->first();
        if ($activeBlock) {
            return back()->with('error', $activeBlock->blockRejectionMessage());
        }

        return DB::transaction(function () use ($community, $user) {
            $lockedCommunity = Community::where('id', $community->id)->lockForUpdate()->firstOrFail();

            // 3. Cek status keanggotaan user di komunitas ini
            $member = CommunityMember::where('user_id', $user->id)
                ->where('community_id', $lockedCommunity->id)
                ->lockForUpdate()
                ->first();

            if ($member && $member->status === 'banned') {
                return back()->with('error', 'Anda telah diblokir dari komunitas ini dan tidak dapat bergabung kembali.');
            }

            if ($member && $member->status === 'active') {
                return back()->with('info', 'Kamu sudah menjadi anggota komunitas ini.');
            }

            if ($member && $member->status === 'left') {
                $member->status = 'active';
                $member->joined_at = now();
                $member->left_at = null;
                $member->save();

                $lockedCommunity->syncMembersCount();

                return back()->with('success', 'Berhasil bergabung kembali dengan komunitas!');
            }

            CommunityMember::create([
                'user_id' => $user->id,
                'community_id' => $lockedCommunity->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $lockedCommunity->syncMembersCount();

            return back()->with('success', 'Berhasil bergabung dengan komunitas!');
        });
    }

    public function leave($id)
    {
        $user = auth()->user();

        if (! $user) {
            abort(403);
        }

        $community = Community::where(function ($q) use ($id) {
            $q->where('id', $id)
              ->orWhere('slug', $id);
        })->firstOrFail();

        return DB::transaction(function () use ($community, $user) {
            $lockedCommunity = Community::where('id', $community->id)->lockForUpdate()->firstOrFail();

            $member = CommunityMember::where('user_id', $user->id)
                ->where('community_id', $lockedCommunity->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $member) {
                return back()->with('info', 'Kamu bukan anggota aktif komunitas ini.');
            }

            $member->status = 'left';
            $member->left_at = now();
            $member->save();

            $lockedCommunity->syncMembersCount();

            return back()->with('success', 'Kamu telah keluar dari komunitas.');
        });
    }
}