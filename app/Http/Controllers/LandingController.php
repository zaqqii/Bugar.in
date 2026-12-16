<?php

namespace App\Http\Controllers;

use App\Models\Community;
use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Support\Str;

class LandingController extends Controller
{
    /*Display the landing page. Shows featured communities, upcoming events, dynamic filters, and platform stats.*/
    public function index()
    {
        $activeCommunitiesQuery = Community::query()
            ->where('is_active', true)
            ->where('is_public', true)
            ->where('verification_status', 'verified');

        $dbCommunities = (clone $activeCommunitiesQuery)
            ->orderByDesc('members_count')
            ->take(6)
            ->get();

        $sportCategories = (clone $activeCommunitiesQuery)
            ->whereNotNull('sport_category')
            ->where('sport_category', '!=', '')
            ->pluck('sport_category')
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->unique(fn ($item) => strtolower($item))
            ->values()
            ->all();

        $cities = (clone $activeCommunitiesQuery)
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->pluck('city')
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->unique(fn ($item) => strtolower($item))
            ->values()
            ->all();

        $popularCommunities = $dbCommunities->isNotEmpty()
            ? $this->mapCommunities($dbCommunities)
            : $this->getFeaturedCommunities();

        if (empty($sportCategories)) {
            $sportCategories = ['Running', 'Badminton', 'Cycling', 'Padel', 'Basketball', 'Futsal'];
        }

        $today = Carbon::now(config('app.timezone', 'Asia/Jakarta'))->toDateString();

        $dbEvents = Event::query()
            ->with('community')
            ->where('is_active', true)
            ->where('status', 'published')
            ->whereDate('event_date', '>=', $today)
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->take(9)
            ->get();
        $upcomingEvents = $dbEvents->isNotEmpty()
            ? $this->mapEvents($dbEvents)
            : $this->getUpcomingEvents();

        $totalCommunitiesCount = (clone $activeCommunitiesQuery)->count();
        $totalEventsCount = Event::query()
            ->where('is_active', true)
            ->where('status', 'published')
            ->count();
        $totalMembersSum = (int) (clone $activeCommunitiesQuery)->sum('members_count');

        $stats = [
<<<<<<< HEAD
            'members'     => $totalMembersSum > 0 ? number_format($totalMembersSum) . '+' : '48,000+',
            'communities' => $totalCommunitiesCount > 0 ? number_format($totalCommunitiesCount) . '+' : '1,250+',
            'events'      => $totalEventsCount > 0 ? number_format($totalEventsCount) . '+' : '320+',
            'rating'      => '4.9',
=======
            'members'     => '48,000+',
            'communities' => '1,250+',
            'events'      => '320+',
>>>>>>> main
        ];

        $leaderboard = $this->getMiniLeaderboard($dbCommunities);

        return view('landing', compact(
            'stats',
            'popularCommunities',
            'upcomingEvents',
            'leaderboard',
            'sportCategories',
            'cities'
        ));
    }

    private function mapCommunities($communities): array
    {
        return $communities->map(function (Community $comm) {
            $sportName = trim((string) ($comm->sport_category ?? 'Olahraga'));
            $sportLower = strtolower($sportName);
            $sportKey = match (true) {
                str_contains($sportLower, 'lari') || str_contains($sportLower, 'run') => 'running',
                str_contains($sportLower, 'padel') => 'padel',
                str_contains($sportLower, 'sepeda') || str_contains($sportLower, 'cycl') || str_contains($sportLower, 'gowes') => 'cycling',
                str_contains($sportLower, 'badminton') || str_contains($sportLower, 'bulutangkis') => 'badminton',
                default => Str::slug($sportName) ?: 'default',
            };

            $locationText = collect([$comm->location, $comm->city])
                ->filter()
                ->implode(', ');

            $coverUrl = 'https://images.unsplash.com/photo-1571008887538-b36bb32f4571?w=400&q=80';
            if (!empty($comm->cover_image)) {
                $coverUrl = Str::startsWith($comm->cover_image, ['http://', 'https://'])
                    ? $comm->cover_image
                    : route('media.show', ['path' => ltrim($comm->cover_image, '/')]);
            }

            $membersCount = (int) ($comm->members_count ?? 0);
            $followersCount = (int) ($comm->followers_count ?? 0);
            $ratingVal = (float) ($comm->average_rating ?? 0);

            return [
                'id'          => $comm->id,
                'name'        => $comm->name,
                'sport'       => $sportName,
                'sport_key'   => $sportKey,
                'location'    => $locationText !== '' ? $locationText : 'Indonesia',
                'members'     => $membersCount >= 1000 ? number_format($membersCount / 1000, 1) . 'K' : number_format($membersCount),
                'followers'   => number_format($followersCount),
                'rating'      => $ratingVal > 0 ? number_format($ratingVal, 1) : '4.8',
                'cover'       => $coverUrl,
                'description' => $comm->description ?: 'Komunitas olahraga aktif yang siap menyambutmu bergabung dan berolahraga bersama.',
            ];
        })->all();
    }

    private function mapEvents($events): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $endOfWeek = (clone $now)->endOfWeek(Carbon::SUNDAY);

        return $events->map(function (Event $event) use ($tz, $now, $endOfWeek) {
            $eventDate = $event->event_date ? Carbon::parse($event->event_date, $tz) : null;
            $period = 'semua';

            if ($eventDate) {
                if ($eventDate->isWeekend()) {
                    $period = 'akhir_pekan';
                } elseif ($eventDate->betweenIncluded($now->copy()->startOfDay(), $endOfWeek)) {
                    $period = 'minggu_ini';
                }
            }

            $dateLabel = $eventDate
                ? $eventDate->locale('id')->isoFormat('ddd, D MMM') . ($event->start_time ? ' • ' . substr((string) $event->start_time, 0, 5) . ' ' . ($event->timezone ?? 'WIB') : '')
                : 'Jadwal Segera Diumumkan';

            $feeValue = (float) ($event->registration_fee ?? 0);
            $feeText = $feeValue <= 0 ? 'Gratis' : 'Rp ' . number_format((int) round($feeValue), 0, ',', '.');
            $slotsUsed = (int) ($event->participants_count ?? 0);
            $slotsTotal = (int) ($event->capacity ?? 0);

            return [
                'id'          => $event->id,
                'title'       => $event->title,
                'community'   => $event->community?->name ?? 'Komunitas Bugar.in',
                'type'        => $event->type ?? 'other',
                'period'      => $period,
                'date'        => $dateLabel,
                'location'    => $event->location ?: ($event->community?->city ?? 'Indonesia'),
                'fee'         => $feeText,
                'fee_value'   => $feeValue,
                'slots_used'  => $slotsUsed,
                'slots_total' => $slotsTotal > 0 ? $slotsTotal : max($slotsUsed, 20),
                'featured'    => ($event->type ?? '') === 'tournament',
            ];
        })->all();
    }

    /* Fallback featured communities when DB has no verified active communities yet.*/
    private function getFeaturedCommunities(): array
    {
        return [
            [
<<<<<<< HEAD
                'id'          => 1,
                'name'        => 'Jakarta Sunday Runners',
                'sport'       => 'Running',
                'sport_key'   => 'running',
                'location'    => 'GBK, Jakarta Pusat',
                'members'     => '2.1K',
                'followers'   => '5,200',
                'rating'      => '4.8',
                'cover'       => 'https://images.unsplash.com/photo-1571008887538-b36bb32f4571?w=400&q=80',
                'description' => 'Komunitas lari ramah pemula. Fun run setiap minggu pagi di GBK.',
            ],
            [
                'id'          => 2,
                'name'        => 'Sudirman Padel Society',
                'sport'       => 'Padel',
                'sport_key'   => 'padel',
                'location'    => 'Sudirman, Jakarta',
                'members'     => '800',
                'followers'   => '1,800',
                'rating'      => '4.9',
                'cover'       => 'https://images.unsplash.com/photo-1554068865-24cecd4e34b8?w=400&q=80',
                'description' => 'Bermain padel bersama, dari beginner sampai advanced level.',
=======
                'id'           => 1,
                'name'         => 'Jakarta Sunday Runners',
                'sport'        => 'Running',
                'sport_key'    => 'running',
                'location'     => 'GBK, Jakarta Pusat',
                'members'      => '2.1K',
                'followers'    => '5,200',
                'schedule'     => 'Minggu, 05:30 WIB',
                'fee'          => 'Gratis',
                'cover'        => 'https://images.unsplash.com/photo-1571008887538-b36bb32f4571?w=400&q=80',
                'description'  => 'Komunitas lari ramah pemula. Fun run setiap minggu pagi di GBK.',
            ],
            [
                'id'           => 2,
                'name'         => 'Sudirman Padel Society',
                'sport'        => 'Padel',
                'sport_key'    => 'padel',
                'location'     => 'Sudirman, Jakarta',
                'members'      => '800',
                'followers'    => '1,800',
                'schedule'     => 'Sabtu & Rabu, 19:00',
                'fee'          => 'Rp 50K',
                'cover'        => 'https://images.unsplash.com/photo-1554068865-24cecd4e34b8?w=400&q=80',
                'description'  => 'Bermain padel bersama, dari beginner sampai advanced level.',
            ],
            [
                'id'           => 3,
                'name'         => 'Bandung Peloton Squad',
                'sport'        => 'Cycling',
                'sport_key'    => 'cycling',
                'location'     => 'Dago, Bandung',
                'members'      => '960',
                'followers'    => '3,400',
                'schedule'     => 'Minggu, 06:00 WIB',
                'fee'          => 'Gratis',
                'cover'        => 'https://images.unsplash.com/photo-1541625602330-2277a4c46182?w=400&q=80',
                'description'  => 'Gowes bareng dari Dago sampai Lembang setiap minggu.',
            ],
            [
                'id'           => 4,
                'name'         => 'Depok Smashers Club',
                'sport'        => 'Badminton',
                'sport_key'    => 'badminton',
                'location'     => 'Margonda, Depok',
                'members'      => '1,140',
                'followers'    => '2,900',
                'schedule'     => 'Selasa & Jumat, 19:30',
                'fee'          => 'Rp 35K',
                'cover'        => 'https://images.unsplash.com/photo-1626224583764-f87db24ac4ea?w=400&q=80',
                'description'  => 'Komunitas bulutangkis aktif bagi penggemar olahraga raket.',
>>>>>>> main
            ],
        ];
    }

    /*Fallback upcoming events when DB has no published active events yet.*/
    private function getUpcomingEvents(): array
    {
        return [
            [
                'id'          => 1,
                'title'       => 'GBK Night Pace 5.8K',
                'community'   => 'Jakarta Sunday Runners',
                'type'        => 'fun_match',
                'period'      => 'akhir_pekan',
                'date'        => 'Sabtu, 20 Okt • 17:30–19:30 WIB',
                'location'    => 'GBK Outdoor Track, Jakarta',
                'fee'         => 'Gratis',
                'fee_value'   => 0,
                'slots_used'  => 75,
                'slots_total' => 100,
                'featured'    => false,
            ],
            [
                'id'          => 2,
                'title'       => 'Beginner Americano Mini Tourney',
                'community'   => 'Sudirman Padel Society',
                'type'        => 'tournament',
                'period'      => 'minggu_ini',
                'date'        => 'Rabu, 23 Okt • 19:00–22:00 WIB',
                'location'    => 'Pacific Court GOR, Jakarta',
                'fee'         => 'Rp 45.000',
                'fee_value'   => 45000,
                'slots_used'  => 14,
                'slots_total' => 16,
                'featured'    => true,
            ],
        ];
    }

    /* Mini leaderboard for homepage showcase.*/
    private function getMiniLeaderboard($communities = null): array
    {
        if ($communities && $communities->isNotEmpty()) {
            return $communities->take(2)->values()->map(function (Community $comm, int $index) {
                $membersCount = (int) ($comm->members_count ?? 0);
                $followersCount = (int) ($comm->followers_count ?? 0);

                return [
                    'rank'        => $index + 1,
                    'name'        => $comm->name,
                    'meta'        => number_format($followersCount) . ' follower | ' . number_format($membersCount) . ' anggota',
                    'points_text' => number_format($membersCount) . ' member',
                    'rank_key'    => $index === 0 ? 'gold' : 'silver',
                ];
            })->all();
        }

        return [
            [
                'rank'        => 1,
                'name'        => 'Jakarta Sunday Runners',
                'meta'        => '5,200 follower | 1,200 anggota',
                'points_text' => '1,200 member',
                'rank_key'    => 'gold',
            ],
            [
                'rank'        => 2,
                'name'        => 'Sudirman Padel Society',
                'meta'        => '1,800 follower | 800 anggota',
                'points_text' => '800 member',
                'rank_key'    => 'silver',
            ],
        ];
    }
}