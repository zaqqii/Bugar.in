<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LeaderboardService
{
    /**
     * Susun data leaderboard per cabang olahraga untuk pengguna yang melihat.
     *
     * Hanya menghitung baris attendances milik participant berstatus 'attended'
     * dengan pengguna role 'user' dan is_active = true. Tidak membaca poin, level,
     * atau streak dan tidak melakukan penulisan ke database.
     *
     * @return array{
     *     period: array{days: int|null, start_date: string|null, label: string},
     *     top_limit: int,
     *     max_categories: int,
     *     default_category: string|null,
     *     categories: array<int, array{
     *         key: string,
     *         label: string,
     *         total_attendances: int,
     *         entries: array<int, array{
     *             position: int,
     *             user_id: int,
     *             name: string,
     *             avatar: string|null,
     *             avatar_url: string|null,
     *             count: int,
     *             is_current_user: bool
     *         }>,
     *         viewer: array{
     *             position: int,
     *             user_id: int,
     *             name: string,
     *             avatar: string|null,
     *             avatar_url: string|null,
     *             count: int,
     *             in_top: bool
     *         }|null
     *     }>
     * }
     */
    public function build(?User $viewer = null): array
    {
        $periodDays = config('leaderboard.period_days', 30);
        $topLimit = max(1, (int) config('leaderboard.top_limit', 10));
        $maxCategories = max(1, (int) config('leaderboard.max_categories', 6));
        $requireVerified = (bool) config('leaderboard.require_verified', false);

        $tz = config('app.timezone', 'Asia/Jakarta');
        $cutoff = null;
        $startDate = null;

        if ($periodDays !== null) {
            $days = max(0, (int) $periodDays);
            $startCarbon = Carbon::now($tz)->startOfDay()->subDays($days);
            $cutoff = $startCarbon->format('Y-m-d H:i:s');
            $startDate = $startCarbon->toDateString();
        }

        $scheduleRows = $this->aggregateScheduleAttendances($cutoff, $requireVerified);
        $eventRows = $this->aggregateEventAttendances($cutoff, $requireVerified);

        $categoryTotals = [];
        $userCategoryCounts = [];

        foreach ($scheduleRows->concat($eventRows) as $row) {
            $categoryKey = mb_strtolower(trim((string) ($row->sport_category ?? '')), 'UTF-8');
            if ($categoryKey === '') {
                continue;
            }

            $userId = (int) $row->user_id;
            $count = (int) $row->attendance_count;
            if ($count <= 0) {
                continue;
            }

            $categoryTotals[$categoryKey] = ($categoryTotals[$categoryKey] ?? 0) + $count;

            if (!isset($userCategoryCounts[$categoryKey][$userId])) {
                $userCategoryCounts[$categoryKey][$userId] = [
                    'user_id' => $userId,
                    'sort_name' => (string) ($row->user_name ?? ''),
                    'count' => 0,
                ];
            }

            $userCategoryCounts[$categoryKey][$userId]['count'] += $count;
        }

        if (empty($categoryTotals)) {
            return [
                'period' => $this->buildPeriodMeta($periodDays, $startDate),
                'top_limit' => $topLimit,
                'max_categories' => $maxCategories,
                'default_category' => null,
                'categories' => [],
            ];
        }

        $categoryKeys = array_keys($categoryTotals);
        usort($categoryKeys, function (string $a, string $b) use ($categoryTotals): int {
            $totalCmp = $categoryTotals[$b] <=> $categoryTotals[$a];
            if ($totalCmp !== 0) {
                return $totalCmp;
            }

            return strcmp($a, $b);
        });

        $selectedCategoryKeys = array_slice($categoryKeys, 0, $maxCategories);
        $viewerId = $viewer instanceof User ? (int) $viewer->id : null;

        $rankedByCategory = [];
        $displayedUserIds = [];

        foreach ($selectedCategoryKeys as $categoryKey) {
            $entries = array_values($userCategoryCounts[$categoryKey] ?? []);
            usort($entries, function (array $a, array $b): int {
                $countCmp = $b['count'] <=> $a['count'];
                if ($countCmp !== 0) {
                    return $countCmp;
                }

                $nameCmp = strcmp(
                    mb_strtolower($a['sort_name'], 'UTF-8'),
                    mb_strtolower($b['sort_name'], 'UTF-8')
                );
                if ($nameCmp !== 0) {
                    return $nameCmp;
                }

                $exactNameCmp = strcmp($a['sort_name'], $b['sort_name']);
                if ($exactNameCmp !== 0) {
                    return $exactNameCmp;
                }

                return $a['user_id'] <=> $b['user_id'];
            });

            $topSlice = [];
            $viewerEntry = null;

            foreach ($entries as $index => $entry) {
                $position = $index + 1;
                $userId = $entry['user_id'];
                $inTop = $position <= $topLimit;

                if ($inTop) {
                    $topSlice[] = [
                        'position' => $position,
                        'user_id' => $userId,
                        'count' => $entry['count'],
                    ];
                    $displayedUserIds[$userId] = true;
                }

                if ($viewerId !== null && $userId === $viewerId) {
                    $viewerEntry = [
                        'position' => $position,
                        'user_id' => $userId,
                        'count' => $entry['count'],
                        'in_top' => $inTop,
                    ];
                    $displayedUserIds[$userId] = true;
                }
            }

            $rankedByCategory[$categoryKey] = [
                'entries' => $topSlice,
                'viewer' => $viewerEntry,
            ];
        }

        $usersMap = empty($displayedUserIds)
            ? collect()
            : User::query()
                ->whereIn('id', array_keys($displayedUserIds))
                ->select(['id', 'name', 'avatar'])
                ->get()
                ->keyBy('id');

        $formattedCategories = [];
        $defaultCategory = null;
        $bestViewerCount = 0;

        foreach ($selectedCategoryKeys as $categoryKey) {
            $categoryData = $rankedByCategory[$categoryKey];

            $hydratedEntries = array_map(function (array $item) use ($usersMap, $viewerId): array {
                $userRecord = $usersMap->get($item['user_id']);
                $avatar = $userRecord?->avatar;

                return [
                    'position' => $item['position'],
                    'user_id' => $item['user_id'],
                    'name' => $userRecord?->name ?? 'Pengguna',
                    'avatar' => $avatar,
                    'avatar_url' => $this->resolveAvatarUrl($avatar),
                    'count' => $item['count'],
                    'is_current_user' => $viewerId !== null && $item['user_id'] === $viewerId,
                ];
            }, $categoryData['entries']);

            $hydratedViewer = null;
            if ($categoryData['viewer'] !== null) {
                $v = $categoryData['viewer'];
                $viewerRecord = $usersMap->get($v['user_id']);
                $viewerAvatar = $viewerRecord?->avatar;

                $hydratedViewer = [
                    'position' => $v['position'],
                    'user_id' => $v['user_id'],
                    'name' => $viewerRecord?->name ?? 'Pengguna',
                    'avatar' => $viewerAvatar,
                    'avatar_url' => $this->resolveAvatarUrl($viewerAvatar),
                    'count' => $v['count'],
                    'in_top' => $v['in_top'],
                ];

                if ($v['count'] > $bestViewerCount) {
                    $bestViewerCount = $v['count'];
                    $defaultCategory = $categoryKey;
                }
            }

            $formattedCategories[] = [
                'key' => $categoryKey,
                'label' => $this->formatCategoryLabel($categoryKey),
                'total_attendances' => $categoryTotals[$categoryKey],
                'entries' => $hydratedEntries,
                'viewer' => $hydratedViewer,
            ];
        }

        if ($defaultCategory === null && !empty($formattedCategories)) {
            $defaultCategory = $formattedCategories[0]['key'];
        }

        return [
            'period' => $this->buildPeriodMeta($periodDays, $startDate),
            'top_limit' => $topLimit,
            'max_categories' => $maxCategories,
            'default_category' => $defaultCategory,
            'categories' => $formattedCategories,
        ];
    }

    private function aggregateScheduleAttendances(?string $cutoff, bool $requireVerified): Collection
    {
        return DB::table('attendances')
            ->join('participants', 'attendances.participant_id', '=', 'participants.id')
            ->join('users', 'participants.user_id', '=', 'users.id')
            ->join('schedules', 'participants.participatable_id', '=', 'schedules.id')
            ->join('communities', 'schedules.community_id', '=', 'communities.id')
            ->where('participants.status', 'attended')
            ->whereIn('participants.participatable_type', [Schedule::class, 'App\Models\Schedule', 'schedule'])
            ->where('users.role', 'user')
            ->where('users.is_active', true)
            ->when($cutoff !== null, fn ($q) => $q->whereNotNull('attendances.check_in_at')->where('attendances.check_in_at', '>=', $cutoff))
            ->when($requireVerified, fn ($q) => $q->where('communities.verification_status', 'verified'))
            ->selectRaw('participants.user_id as user_id, users.name as user_name, LOWER(TRIM(communities.sport_category)) as sport_category, COUNT(attendances.id) as attendance_count')
            ->groupByRaw('participants.user_id, users.name, LOWER(TRIM(communities.sport_category))')
            ->get();
    }

    private function aggregateEventAttendances(?string $cutoff, bool $requireVerified): Collection
    {
        $categoryExpr = "LOWER(TRIM(COALESCE(NULLIF(TRIM(events.sport_category), ''), communities.sport_category)))";

        return DB::table('attendances')
            ->join('participants', 'attendances.participant_id', '=', 'participants.id')
            ->join('users', 'participants.user_id', '=', 'users.id')
            ->join('events', 'participants.participatable_id', '=', 'events.id')
            ->join('communities', 'events.community_id', '=', 'communities.id')
            ->where('participants.status', 'attended')
            ->whereIn('participants.participatable_type', [Event::class, 'App\Models\Event', 'event'])
            ->where('users.role', 'user')
            ->where('users.is_active', true)
            ->when($cutoff !== null, fn ($q) => $q->whereNotNull('attendances.check_in_at')->where('attendances.check_in_at', '>=', $cutoff))
            ->when($requireVerified, fn ($q) => $q->where('communities.verification_status', 'verified'))
            ->selectRaw("participants.user_id as user_id, users.name as user_name, {$categoryExpr} as sport_category, COUNT(attendances.id) as attendance_count")
            ->groupByRaw("participants.user_id, users.name, {$categoryExpr}")
            ->get();
    }

    private function buildPeriodMeta(mixed $periodDays, ?string $startDate): array
    {
        if ($periodDays === null) {
            return [
                'days' => null,
                'start_date' => null,
                'label' => 'Semua waktu',
            ];
        }

        $days = max(0, (int) $periodDays);

        return [
            'days' => $days,
            'start_date' => $startDate,
            'label' => $days . ' hari terakhir',
        ];
    }

    private function formatCategoryLabel(string $normalizedKey): string
    {
        $mappedLabel = config("leaderboard.category_labels.{$normalizedKey}");
        if (is_string($mappedLabel) && $mappedLabel !== '') {
            return $mappedLabel;
        }

        return mb_strtoupper(mb_substr($normalizedKey, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_substr($normalizedKey, 1, null, 'UTF-8');
    }

    private function resolveAvatarUrl(?string $avatar): ?string
    {
        $avatar = trim((string) $avatar);
        if ($avatar === '') {
            return null;
        }

        return Str::startsWith($avatar, ['http://', 'https://'])
            ? $avatar
            : Storage::url($avatar);
    }
}
