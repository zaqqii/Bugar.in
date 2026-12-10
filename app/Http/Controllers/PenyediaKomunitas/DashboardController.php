<?php

namespace App\Http\Controllers\PenyediaKomunitas;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Event;
use App\Models\Schedule;
use App\Services\ProviderStatsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class DashboardController extends Controller
{
    private const EVENT_STATUS_LABELS = [
        'draft' => 'Draft',
        'published' => 'Pendaftaran Dibuka',
        'registration_closed' => 'Pendaftaran Ditutup',
        'ongoing' => 'Sedang Berlangsung',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    private const SCHEDULE_STATUS_LABELS = [
        'open' => 'Buka',
        'almost_full' => 'Hampir Penuh',
        'full' => 'Penuh',
        'cancelled' => 'Dibatalkan',
        'completed' => 'Selesai',
    ];

    public function index(ProviderStatsService $providerStatsService)
    {
        $user = Auth::user();

        $community = Community::where('owner_id', $user->id)
            ->withCount([
                'members as active_members_count' => fn($q) => $q->where('status', 'active'),
                'members as pending_members_count' => fn($q) => $q->where('status', 'pending'),
            ])
            ->first();

        if (!$community) {
            return view('penyedia-komunitas.dashboard', [
                'community' => null,
                'stats' => null,
                'providerStats' => null,
                'upcomingItems' => collect(),
                'pendingMembers' => collect(),
            ]);
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $todayStr = $now->toDateString();
        $nowTimeStr = $now->format('H:i:s');

        $eventUpcomingWindow = function ($query) use ($todayStr, $nowTimeStr) {
            $query->where(function ($q) use ($todayStr, $nowTimeStr) {
                $q->whereDate('event_date', '>', $todayStr)
                    ->orWhere(function ($sub) use ($todayStr, $nowTimeStr) {
                        $sub->whereDate('event_date', '=', $todayStr)
                            ->where(function ($timeSub) use ($nowTimeStr) {
                                $timeSub->where('status', 'ongoing')
                                    ->orWhere(function ($t) use ($nowTimeStr) {
                                        $t->whereNotNull('end_time')->where('end_time', '>=', $nowTimeStr);
                                    })
                                    ->orWhere(function ($t) use ($nowTimeStr) {
                                        $t->whereNull('end_time')->where('start_time', '>=', $nowTimeStr);
                                    });
                            });
                    });
            });
        };

        $scheduleUpcomingWindow = function ($query) use ($todayStr, $nowTimeStr) {
            $query->where(function ($q) use ($todayStr, $nowTimeStr) {
                $q->whereDate('date', '>', $todayStr)
                    ->orWhere(function ($sub) use ($todayStr, $nowTimeStr) {
                        $sub->whereDate('date', '=', $todayStr)
                            ->where('end_time', '>=', $nowTimeStr);
                    });
            });
        };

        $upcomingEventsQuery = $community->events()
            ->where('is_active', true)
            ->whereIn('status', ['published', 'registration_closed', 'ongoing']);
        $eventUpcomingWindow($upcomingEventsQuery);

        $upcomingSchedulesQuery = $community->schedules()
            ->where('is_active', true)
            ->whereNull('cancelled_at')
            ->whereIn('status', ['open', 'almost_full', 'full']);
        $scheduleUpcomingWindow($upcomingSchedulesQuery);

        $totalUpcomingActivities = (clone $upcomingEventsQuery)->count()
            + (clone $upcomingSchedulesQuery)->count();

        $providerStats = $providerStatsService->getCommunityStats(
            $community,
            ProviderStatsService::PERIOD_ALL,
            null,
            null,
            $user
        );

        $followersCount = $community->followers()->count();

        $stats = [
            'active_members' => $community->active_members_count ?? 0,
            'followers' => $followersCount,
            'attended_participants' => $providerStats['summary']['attended_count'],
            'registrants_count' => $providerStats['summary']['registrants_count'],
            'events_count' => $providerStats['summary']['events_count'],
            'reports_count' => $providerStats['summary']['reports_count'],
            'approved_payments_count' => $providerStats['summary']['approved_payments_count'],
            'gross_revenue' => $providerStats['summary']['gross_revenue'],
            'platform_share' => $providerStats['summary']['platform_share'],
            'provider_share' => $providerStats['summary']['provider_share'],
            'revenue_note' => $providerStats['summary']['revenue_note'],
            'upcoming_activities' => $totalUpcomingActivities,
        ];

        $upcomingEvents = (clone $upcomingEventsQuery)
            ->orderBy('event_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->limit(5)
            ->get()
            ->map(fn(Event $event) => $this->formatEventRow($event));

        $upcomingSchedules = (clone $upcomingSchedulesQuery)
            ->orderBy('date', 'asc')
            ->orderBy('start_time', 'asc')
            ->limit(5)
            ->get()
            ->map(fn(Schedule $schedule) => $this->formatScheduleRow($schedule));

        $upcomingItems = $upcomingEvents->concat($upcomingSchedules)
            ->sortBy('raw_datetime')
            ->values()
            ->take(5);

        $pendingMembers = $community->members()
            ->with(['user' => fn($q) => $q->select('id', 'name', 'avatar', 'username')])
            ->where('status', 'pending')
            ->orderBy('joined_at')
            ->limit(5)
            ->get();

        return view('penyedia-komunitas.dashboard', compact(
            'community',
            'stats',
            'providerStats',
            'upcomingItems',
            'pendingMembers'
        ));
    }

    public function statistik(Request $request, ProviderStatsService $providerStatsService)
    {
        $user = Auth::user();
        $community = Community::where('owner_id', $user->id)->first();
        $periodOptions = ProviderStatsService::availablePeriods();
        $eventStatusLabels = self::EVENT_STATUS_LABELS;

        $selectedPeriod = trim((string) $request->query('period', ProviderStatsService::PERIOD_ALL));
        if ($selectedPeriod === '') {
            $selectedPeriod = ProviderStatsService::PERIOD_ALL;
        }

        $startDate = $request->filled('start_date') ? trim((string) $request->query('start_date')) : null;
        $endDate = $request->filled('end_date') ? trim((string) $request->query('end_date')) : null;

        if (!$community) {
            return view('penyedia-komunitas.statistik.index', [
                'community' => null,
                'stats' => null,
                'periodOptions' => $periodOptions,
                'selectedPeriod' => $selectedPeriod,
                'startDate' => $startDate,
                'endDate' => $endDate,
                'filterError' => null,
                'hasAnyData' => false,
                'eventStatusLabels' => $eventStatusLabels,
            ]);
        }

        $filterError = null;
        try {
            $stats = $providerStatsService->getCommunityStats(
                $community,
                $selectedPeriod,
                $startDate,
                $endDate,
                $user
            );
            $selectedPeriod = $stats['period']['key'];
        } catch (InvalidArgumentException $e) {
            $filterError = $e->getMessage();
            $stats = $providerStatsService->getCommunityStats(
                $community,
                ProviderStatsService::PERIOD_ALL,
                null,
                null,
                $user
            );
            $selectedPeriod = ProviderStatsService::PERIOD_ALL;
        }

        $hasAnyData = ($stats['summary']['events_count'] > 0)
            || ($stats['summary']['registrants_count'] > 0)
            || ($stats['summary']['reports_count'] > 0)
            || ($stats['summary']['approved_payments_count'] > 0)
            || ($stats['cancelled_events']['approved_payments_count'] > 0)
            || ! empty($stats['events']);

        return view('penyedia-komunitas.statistik.index', compact(
            'community',
            'stats',
            'periodOptions',
            'selectedPeriod',
            'startDate',
            'endDate',
            'filterError',
            'hasAnyData',
            'eventStatusLabels'
        ));
    }

    private function formatEventRow(Event $event): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $timezoneLabel = $this->eventTimezone($event);
        $filled = $event->participants_count;
        $capacity = $event->capacity;
        $isFull = $capacity !== null && $filled >= $capacity;
        $percentage = $event->fillPercentage();
        $date = Carbon::parse($event->event_date, $tz)->locale('id');
        $startTime = substr($event->start_time, 0, 5);
        $rawDatetime = Carbon::parse($date->format('Y-m-d') . ' ' . $event->start_time, $tz);

        return [
            'type' => 'event',
            'raw_datetime' => $rawDatetime,
            'date_month' => $date->isoFormat('MMM'),
            'date_day' => $date->format('d'),
            'title' => $event->title,
            'time_label' => $date->isoFormat('dddd') . ', ' . $startTime . ' ' . $timezoneLabel,
            'location' => $event->location,
            'slots_filled' => $filled,
            'slots_total' => $capacity ?? '∞',
            'percentage' => $percentage . '%',
            'is_full' => $isFull,
            'status_label' => self::EVENT_STATUS_LABELS[$event->status] ?? $event->status,
            'status_color' => $isFull ? 'var(--color-gray-200)' : 'var(--color-primary-100)',
            'status_dot_color' => $isFull ? '#94a3b8' : 'var(--color-primary-500)',
            'action_url' => route('penyedia-komunitas.events.edit', $event),
            'is_recurring' => false,
        ];
    }

    private function formatScheduleRow(Schedule $schedule): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $timezoneLabel = $this->timezoneLabel($tz);
        $filled = $schedule->filledCount();
        $capacity = $schedule->capacity;
        $isFull = $capacity !== null && $filled >= $capacity;
        $percentage = $schedule->fillPercentage();

        $date = $schedule->date
            ? Carbon::parse($schedule->date, $tz)->locale('id')
            : $this->nextOccurrence($schedule->day_of_week)->locale('id');

        $startTime = substr($schedule->start_time, 0, 5);
        $rawDatetime = $schedule->date
            ? $schedule->startsAt()
            : $date->copy()->setTimeFromTimeString($schedule->start_time);

        return [
            'type' => 'schedule',
            'raw_datetime' => $rawDatetime,
            'date_month' => $date->isoFormat('MMM'),
            'date_day' => $date->format('d'),
            'title' => $schedule->title,
            'time_label' => $schedule->dayLabel() . ', ' . $startTime . ' ' . $timezoneLabel,
            'location' => $schedule->location ?? '-',
            'slots_filled' => $filled,
            'slots_total' => $capacity ?? '∞',
            'percentage' => $percentage . '%',
            'is_full' => $isFull,
            'status_label' => self::SCHEDULE_STATUS_LABELS[$schedule->status] ?? $schedule->status,
            'status_color' => $isFull ? 'var(--color-gray-200)' : 'var(--color-primary-100)',
            'status_dot_color' => $isFull ? '#94a3b8' : 'var(--color-primary-500)',
            'action_url' => route('penyedia-komunitas.jadwal.show', $schedule),
            'is_recurring' => (bool) $schedule->is_recurring,
        ];
    }

    private function nextOccurrence(string $dayOfWeek): Carbon
    {
        $map = [
            'monday' => Carbon::MONDAY,
            'tuesday' => Carbon::TUESDAY,
            'wednesday' => Carbon::WEDNESDAY,
            'thursday' => Carbon::THURSDAY,
            'friday' => Carbon::FRIDAY,
            'saturday' => Carbon::SATURDAY,
            'sunday' => Carbon::SUNDAY,
        ];

        $targetDow = $map[strtolower(trim($dayOfWeek))] ?? Carbon::MONDAY;
        $tz = config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::now($tz)->startOfDay();

        return $today->dayOfWeek === $targetDow ? $today : $today->next($targetDow);
    }

    private function eventTimezone(Event $event): string
    {
        if (preg_match('/(?:^|\n)Zona Waktu Acara:\s*(WIB|WITA|WIT)(?:\n|$)/', (string) $event->requirements, $matches)) {
            return $matches[1];
        }

        return in_array($event->timezone, ['WIB', 'WITA', 'WIT'], true) ? $event->timezone : 'WIB';
    }

    private function timezoneLabel(string $timezone): string
    {
        return match ($timezone) {
            'Asia/Makassar', 'Asia/Ujung_Pandang' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => 'WIB',
        };
    }
}
