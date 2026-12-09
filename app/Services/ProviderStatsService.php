<?php

namespace App\Services;

use App\Models\Community;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Report;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Service statistik penyedia komunitas dan perhitungan bagi hasil (read-only).
 *
 * Seluruh query bersifat baca-saja (SELECT/agregasi) tanpa memodifikasi tabel mana pun.
 * Pendapatan hanya dihitung dari payments berstatus approved dengan tujuan event_registration
 * menggunakan snapshot payments.amount (Keputusan K3), serta menampilkan simulasi pembagian
 * 10% platform (dibulatkan ke rupiah penuh) dan 90% penyedia sebagai selisihnya (Keputusan K4).
 */
class ProviderStatsService
{
    public const PLATFORM_FEE_RATE = 0.10;

    public const PERIOD_ALL = 'all';
    public const PERIOD_TODAY = 'today';
    public const PERIOD_LAST_7_DAYS = '7d';
    public const PERIOD_LAST_30_DAYS = '30d';
    public const PERIOD_THIS_MONTH = 'this_month';
    public const PERIOD_LAST_MONTH = 'last_month';
    public const PERIOD_THIS_YEAR = 'this_year';
    public const PERIOD_CUSTOM = 'custom';

    public const PERIOD_OPTIONS = [
        self::PERIOD_ALL => 'Semua waktu',
        self::PERIOD_TODAY => 'Hari ini',
        self::PERIOD_LAST_7_DAYS => '7 hari terakhir',
        self::PERIOD_LAST_30_DAYS => '30 hari terakhir',
        self::PERIOD_THIS_MONTH => 'Bulan ini',
        self::PERIOD_LAST_MONTH => 'Bulan lalu',
        self::PERIOD_THIS_YEAR => 'Tahun ini',
        self::PERIOD_CUSTOM => 'Rentang tanggal',
    ];

    /**
     * Daftar opsi filter periode yang didukung.
     *
     * @return array<string, string>
     */
    public static function availablePeriods(): array
    {
        return self::PERIOD_OPTIONS;
    }

    /**
     * Hitung pembagian pendapatan kotor 10% platform (round rupiah penuh) dan 90% penyedia (selisih).
     *
     * @return array{gross_revenue: int, platform_fee_rate: float, platform_share: int, provider_share: int}
     */
    public function calculateRevenueSplit(int $grossRevenue): array
    {
        if ($grossRevenue < 0) {
            throw new InvalidArgumentException('Pendapatan kotor tidak boleh bernilai negatif.');
        }

        $platformShare = (int) round($grossRevenue * self::PLATFORM_FEE_RATE, 0, PHP_ROUND_HALF_UP);
        $providerShare = $grossRevenue - $platformShare;

        return [
            'gross_revenue' => $grossRevenue,
            'platform_fee_rate' => self::PLATFORM_FEE_RATE,
            'platform_share' => $platformShare,
            'provider_share' => $providerShare,
        ];
    }

    /**
     * Selesaikan rentang tanggal periode statistik menjadi objek Carbon awal/akhir hari.
     *
     * @return array{key: string, label: string, start_date: ?string, end_date: ?string, start_at: ?Carbon, end_at: ?Carbon}
     */
    public function resolvePeriodRange(
        ?string $period = self::PERIOD_ALL,
        CarbonInterface|string|null $startDate = null,
        CarbonInterface|string|null $endDate = null
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);

        if (($period === null || trim($period) === '') && ($startDate !== null || $endDate !== null)) {
            $key = self::PERIOD_CUSTOM;
        } else {
            $key = ($period === null || trim($period) === '') ? self::PERIOD_ALL : trim($period);
        }

        if (! array_key_exists($key, self::PERIOD_OPTIONS)) {
            throw new InvalidArgumentException("Periode statistik '{$key}' tidak dikenali.");
        }

        $startAt = null;
        $endAt = null;

        switch ($key) {
            case self::PERIOD_ALL:
                break;
            case self::PERIOD_TODAY:
                $startAt = $now->copy()->startOfDay();
                $endAt = $now->copy()->endOfDay();
                break;
            case self::PERIOD_LAST_7_DAYS:
                $startAt = $now->copy()->subDays(6)->startOfDay();
                $endAt = $now->copy()->endOfDay();
                break;
            case self::PERIOD_LAST_30_DAYS:
                $startAt = $now->copy()->subDays(29)->startOfDay();
                $endAt = $now->copy()->endOfDay();
                break;
            case self::PERIOD_THIS_MONTH:
                $startAt = $now->copy()->startOfMonth()->startOfDay();
                $endAt = $now->copy()->endOfMonth()->endOfDay();
                break;
            case self::PERIOD_LAST_MONTH:
                $prevMonth = $now->copy()->subMonthNoOverflow();
                $startAt = $prevMonth->copy()->startOfMonth()->startOfDay();
                $endAt = $prevMonth->copy()->endOfMonth()->endOfDay();
                break;
            case self::PERIOD_THIS_YEAR:
                $startAt = $now->copy()->startOfYear()->startOfDay();
                $endAt = $now->copy()->endOfYear()->endOfDay();
                break;
            case self::PERIOD_CUSTOM:
                if ($startDate === null && $endDate === null) {
                    throw new InvalidArgumentException('Periode custom memerlukan minimal start_date atau end_date.');
                }

                $startAt = $startDate !== null
                    ? $this->parseDateInput($startDate, $tz)->startOfDay()
                    : null;
                $endAt = $endDate !== null
                    ? $this->parseDateInput($endDate, $tz)->endOfDay()
                    : null;

                if ($startAt !== null && $endAt !== null && $startAt->gt($endAt)) {
                    throw new InvalidArgumentException('Tanggal mulai tidak boleh lebih besar dari tanggal akhir.');
                }
                break;
        }

        return [
            'key' => $key,
            'label' => self::PERIOD_OPTIONS[$key],
            'start_date' => $startAt?->toDateString(),
            'end_date' => $endAt?->toDateString(),
            'start_at' => $startAt,
            'end_at' => $endAt,
        ];
    }

    /**
     * Ambil ringkasan statistik dan rincian per event untuk satu komunitas penyedia.
     *
     * @return array<string, mixed>
     */
    public function getCommunityStats(
        Community $community,
        ?string $period = self::PERIOD_ALL,
        CarbonInterface|string|null $startDate = null,
        CarbonInterface|string|null $endDate = null,
        ?User $actor = null
    ): array {
        if ($actor !== null && ! $actor->isAdmin() && (int) $community->owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('Anda tidak berhak mengakses statistik komunitas ini.');
        }

        $range = $this->resolvePeriodRange($period, $startDate, $endDate);
        $communityId = (int) $community->getKey();

        $eventsInPeriod = $this->queryEventsInPeriod($communityId, $range);
        $participantStats = $this->queryParticipantAggregates($communityId, $range);
        $paymentStats = $this->queryApprovedPaymentAggregates($communityId, $range);

        $allEvents = $this->mergeBreakdownEvents($communityId, $eventsInPeriod, $participantStats, $paymentStats);

        $activeGrossRevenue = 0;
        $activeApprovedPaymentsCount = 0;
        $cancelledApprovedPaymentsCount = 0;
        $cancelledGrossRevenue = 0;
        $cancelledItems = [];

        foreach ($paymentStats as $eventId => $paymentRow) {
            $eventGross = $this->toRupiahInt($paymentRow->gross_revenue);
            $eventApprovedCount = (int) $paymentRow->approved_payments_count;

            if ($paymentRow->event_status === 'cancelled') {
                $cancelledApprovedPaymentsCount += $eventApprovedCount;
                $cancelledGrossRevenue += $eventGross;

                $eventModel = $allEvents->get($eventId);
                $split = $this->calculateRevenueSplit($eventGross);
                $cancelledItems[] = [
                    'event_id' => (int) $eventId,
                    'title' => $eventModel?->title ?? ('Event #' . $eventId),
                    'event_date' => $eventModel?->event_date?->toDateString(),
                    'approved_payments_count' => $eventApprovedCount,
                    'gross_revenue' => $split['gross_revenue'],
                    'platform_share' => $split['platform_share'],
                    'provider_share' => $split['provider_share'],
                ];
            } else {
                $activeApprovedPaymentsCount += $eventApprovedCount;
                $activeGrossRevenue += $eventGross;
            }
        }

        $activeSplit = $this->calculateRevenueSplit($activeGrossRevenue);
        $cancelledSplit = $this->calculateRevenueSplit($cancelledGrossRevenue);

        $eventBreakdown = $allEvents
            ->sortByDesc(function (Event $event) {
                $datePart = $event->event_date?->toDateString()
                    ?? $event->created_at?->toDateString()
                    ?? '0000-00-00';

                return sprintf('%s-%010d', $datePart, $event->id);
            })
            ->values()
            ->map(function (Event $event) use ($participantStats, $paymentStats): array {
                $pRow = $participantStats->get($event->id);
                $payRow = $paymentStats->get($event->id);

                $gross = $payRow ? $this->toRupiahInt($payRow->gross_revenue) : 0;
                $split = $this->calculateRevenueSplit($gross);

                return [
                    'event_id' => (int) $event->id,
                    'title' => (string) $event->title,
                    'slug' => (string) $event->slug,
                    'event_date' => $event->event_date?->toDateString(),
                    'status' => (string) $event->status,
                    'is_cancelled' => $event->status === 'cancelled',
                    'current_registration_fee' => $this->toRupiahInt($event->registration_fee),
                    'registrants_count' => (int) ($pRow->registrants_count ?? 0),
                    'attended_count' => (int) ($pRow->attended_count ?? 0),
                    'approved_payments_count' => (int) ($payRow->approved_payments_count ?? 0),
                    'gross_revenue' => $split['gross_revenue'],
                    'platform_share' => $split['platform_share'],
                    'provider_share' => $split['provider_share'],
                ];
            })
            ->all();

        usort($cancelledItems, static fn (array $a, array $b): int => $b['event_id'] <=> $a['event_id']);

        $totalRegistrants = (int) $participantStats->sum(static fn ($row) => (int) $row->registrants_count);
        $totalAttended = (int) $participantStats->sum(static fn ($row) => (int) $row->attended_count);
        $reportsCount = $this->queryCommunityReportsCount($communityId, $range);

        return [
            'community' => [
                'id' => $communityId,
                'name' => (string) $community->name,
                'slug' => (string) $community->slug,
            ],
            'period' => [
                'key' => $range['key'],
                'label' => $range['label'],
                'start_date' => $range['start_date'],
                'end_date' => $range['end_date'],
            ],
            'summary' => [
                'events_count' => $eventsInPeriod->count(),
                'cancelled_events_count' => $eventsInPeriod->where('status', 'cancelled')->count(),
                'registrants_count' => $totalRegistrants,
                'attended_count' => $totalAttended,
                'reports_count' => $reportsCount,
                'approved_payments_count' => $activeApprovedPaymentsCount,
                'gross_revenue' => $activeSplit['gross_revenue'],
                'platform_fee_rate' => $activeSplit['platform_fee_rate'],
                'platform_share' => $activeSplit['platform_share'],
                'provider_share' => $activeSplit['provider_share'],
                'revenue_note' => 'Perhitungan bagi hasil 10% platform dan 90% penyedia bersifat informasi; sistem tidak memotong dana secara otomatis.',
            ],
            'cancelled_events' => [
                'events_count' => count($cancelledItems),
                'approved_payments_count' => $cancelledApprovedPaymentsCount,
                'gross_revenue' => $cancelledSplit['gross_revenue'],
                'platform_share' => $cancelledSplit['platform_share'],
                'provider_share' => $cancelledSplit['provider_share'],
                'note' => 'Event yang dibatalkan dengan pembayaran disetujui dipisahkan dari pendapatan aktif karena sistem tidak memproses refund otomatis.',
                'items' => $cancelledItems,
            ],
            'events' => $eventBreakdown,
        ];
    }

    private function parseDateInput(CarbonInterface|string $value, string $timezone): Carbon
    {
        try {
            if ($value instanceof CarbonInterface) {
                return Carbon::instance($value)->setTimezone($timezone);
            }

            return Carbon::parse($value, $timezone);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('Format tanggal periode tidak valid.', 0, $e);
        }
    }

    private function toRupiahInt(mixed $amount): int
    {
        return (int) round((float) ($amount ?? 0), 0, PHP_ROUND_HALF_UP);
    }

    /**
     * @param array{start_date: ?string, end_date: ?string, start_at: ?Carbon, end_at: ?Carbon} $range
     */
    private function queryEventsInPeriod(int $communityId, array $range)
    {
        $query = Event::query()
            ->select(['id', 'title', 'slug', 'event_date', 'status', 'registration_fee', 'created_at'])
            ->where('community_id', $communityId);

        if ($range['start_at'] !== null || $range['end_at'] !== null) {
            $query->where(function ($sub) use ($range) {
                $sub->where(function ($dated) use ($range) {
                    $dated->whereNotNull('event_date');
                    if ($range['start_date'] !== null) {
                        $dated->whereDate('event_date', '>=', $range['start_date']);
                    }
                    if ($range['end_date'] !== null) {
                        $dated->whereDate('event_date', '<=', $range['end_date']);
                    }
                })->orWhere(function ($undated) use ($range) {
                    $undated->whereNull('event_date');
                    if ($range['start_at'] !== null) {
                        $undated->where('created_at', '>=', $range['start_at']->toDateTimeString());
                    }
                    if ($range['end_at'] !== null) {
                        $undated->where('created_at', '<=', $range['end_at']->toDateTimeString());
                    }
                });
            });
        }

        return $query->get()->keyBy('id');
    }

    /**
     * @param array{start_at: ?Carbon, end_at: ?Carbon} $range
     */
    private function queryParticipantAggregates(int $communityId, array $range)
    {
        $query = DB::table('participants')
            ->join('events', 'events.id', '=', 'participants.participatable_id')
            ->where('participants.participatable_type', Event::class)
            ->where('events.community_id', $communityId)
            ->whereNull('events.deleted_at');

        if ($range['start_at'] !== null) {
            $query->whereRaw('COALESCE(participants.registered_at, participants.created_at) >= ?', [
                $range['start_at']->toDateTimeString(),
            ]);
        }

        if ($range['end_at'] !== null) {
            $query->whereRaw('COALESCE(participants.registered_at, participants.created_at) <= ?', [
                $range['end_at']->toDateTimeString(),
            ]);
        }

        return $query
            ->selectRaw("
                participants.participatable_id AS event_id,
                SUM(CASE WHEN participants.status != 'cancelled' THEN 1 ELSE 0 END) AS registrants_count,
                SUM(CASE WHEN participants.status = 'attended' THEN 1 ELSE 0 END) AS attended_count
            ")
            ->groupBy('participants.participatable_id')
            ->get()
            ->keyBy('event_id');
    }

    /**
     * @param array{start_at: ?Carbon, end_at: ?Carbon} $range
     */
    private function queryApprovedPaymentAggregates(int $communityId, array $range)
    {
        $query = DB::table('payments')
            ->join('participants', 'participants.id', '=', 'payments.participant_id')
            ->join('events', 'events.id', '=', 'participants.participatable_id')
            ->where('payments.purpose', Payment::PURPOSE_EVENT_REGISTRATION)
            ->where('payments.status', Payment::STATUS_APPROVED)
            ->where('payments.community_id', $communityId)
            ->where('participants.participatable_type', Event::class)
            ->where('events.community_id', $communityId)
            ->whereNull('events.deleted_at');

        if ($range['start_at'] !== null) {
            $query->whereRaw('COALESCE(payments.reviewed_at, payments.created_at) >= ?', [
                $range['start_at']->toDateTimeString(),
            ]);
        }

        if ($range['end_at'] !== null) {
            $query->whereRaw('COALESCE(payments.reviewed_at, payments.created_at) <= ?', [
                $range['end_at']->toDateTimeString(),
            ]);
        }

        return $query
            ->selectRaw('
                events.id AS event_id,
                events.status AS event_status,
                COUNT(payments.id) AS approved_payments_count,
                COALESCE(SUM(payments.amount), 0) AS gross_revenue
            ')
            ->groupBy('events.id', 'events.status')
            ->get()
            ->keyBy('event_id');
    }

    private function mergeBreakdownEvents(int $communityId, $eventsInPeriod, $participantStats, $paymentStats)
    {
        $missingIds = collect()
            ->merge($participantStats->keys())
            ->merge($paymentStats->keys())
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->reject(static fn (int $id) => $eventsInPeriod->has($id))
            ->values();

        if ($missingIds->isEmpty()) {
            return $eventsInPeriod;
        }

        $extraEvents = Event::query()
            ->select(['id', 'title', 'slug', 'event_date', 'status', 'registration_fee', 'created_at'])
            ->where('community_id', $communityId)
            ->whereIn('id', $missingIds->all())
            ->get()
            ->keyBy('id');

        return $eventsInPeriod->union($extraEvents);
    }

    /**
     * @param array{start_at: ?Carbon, end_at: ?Carbon} $range
     */
    private function queryCommunityReportsCount(int $communityId, array $range): int
    {
        $query = Report::query()
            ->where('reportable_type', Community::class)
            ->where('reportable_id', $communityId);

        if ($range['start_at'] !== null) {
            $query->where('created_at', '>=', $range['start_at']->toDateTimeString());
        }

        if ($range['end_at'] !== null) {
            $query->where('created_at', '<=', $range['end_at']->toDateTimeString());
        }

        return (int) $query->count();
    }
}
