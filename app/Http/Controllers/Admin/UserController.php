<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Community;
use App\Models\Event;
use App\Models\Payment;
use App\Models\PointsHistory;
use App\Models\Schedule;
use App\Models\User;
use App\Services\StreakService;
use App\Services\SuspensionService;
use App\Services\UserLevelService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class UserController extends Controller
{
    /**
     * Tampilkan halaman data pengguna dengan ringkasan, grafik, filter, dan pagination.
     */
    public function index(Request $request)
    {
        // 1. Ringkasan Metrik / KPI Pengguna
        $stats = [
            'total_users' => User::count(),
            'regular_users' => User::where('role', 'user')->count(),
            'community_owners' => User::where('role', 'community_owner')->count(),
            'new_this_month' => User::where('created_at', '>=', now()->startOfMonth())->count(),
            'active_users' => User::where('is_active', true)->count(),
            'suspended_users' => User::where('is_active', false)->count(),
            'users_in_communities' => User::where('role', 'user')->whereHas('joinedCommunities')->count(),
            'total_points_distributed' => User::sum('total_points'),
        ];

        // 2. Data Grafik Pendaftaran 6 Bulan Terakhir
        $registrationChart = [
            'labels' => [],
            'data' => [],
        ];
        
        $centerDate = now()->copy();
        for ($i = -3; $i <= 3; $i++) {
            $date = $centerDate->copy()->addMonths($i);
            $label = $date->isoFormat('MMM YYYY');
            $count = User::whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();

            $registrationChart['labels'][] = $label;
            $registrationChart['data'][] = $count;
        }

        // 3. Data Grafik Distribusi Peran Pengguna
        $roleDistribution = [
            'user' => $stats['regular_users'],
            'community_owner' => $stats['community_owners'],
            'admin' => User::where('role', 'admin')->count(),
        ];

        // 4. Query Data Pengguna dengan Filter
        $query = User::query();

        // Pencarian (Nama, Username, Email, Telepon)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Filter Role
        if ($request->filled('role') && in_array($request->role, ['user', 'community_owner', 'admin'])) {
            $query->where('role', $request->role);
        }

        // Filter Status Aktif
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        // Filter Status Bergabung Komunitas
        if ($request->filled('community_status')) {
            if ($request->community_status === 'has_community') {
                $query->whereHas('joinedCommunities');
            } elseif ($request->community_status === 'no_community') {
                $query->whereDoesntHave('joinedCommunities');
            }
        }

        // Filter Komunitas Spesifik
        if ($request->filled('community_id')) {
            $query->whereHas('joinedCommunities', function ($q) use ($request) {
                $q->where('communities.id', $request->community_id);
            });
        }

        // Sorting
        switch ($request->get('sort', 'latest')) {
            case 'oldest':
                $query->oldest();
                break;
            case 'points_high':
                $query->orderByDesc('total_points');
                break;
            case 'points_low':
                $query->orderBy('total_points');
                break;
            case 'name_asc':
                $query->orderBy('name');
                break;
            case 'name_desc':
                $query->orderByDesc('name');
                break;
            case 'latest':
            default:
                $query->latest();
                break;
        }

        // Eager-loading relasi komunitas dan pagination
        $users = $query->with([
            'joinedCommunities' => function ($q) {
                $q->select('communities.id', 'communities.name', 'communities.slug', 'communities.sport_category', 'communities.city', 'communities.logo');
            },
            'ownedCommunities' => function ($q) {
                $q->select('communities.id', 'communities.owner_id', 'communities.name', 'communities.slug', 'communities.sport_category', 'communities.city', 'communities.verification_status', 'communities.is_active', 'communities.members_count', 'communities.followers_count');
            }
        ])->paginate(10)->withQueryString();

        // Daftar semua komunitas aktif untuk opsi filter dropdown
        $communitiesList = Community::where('is_active', true)
            ->orderBy('name')
            ->select('id', 'name', 'sport_category')
            ->get();

        // Jika request via AJAX / Fetch dari Alpine.js
        if ($request->ajax()) {
            return response()->json([
                'html' => view('admin.users', compact(
                    'users',
                    'stats',
                    'registrationChart',
                    'roleDistribution',
                    'communitiesList'
                ))->fragment('users-table'),
                'total' => $users->total(),
            ]);
        }

        return view('admin.users', compact(
            'users',
            'stats',
            'registrationChart',
            'roleDistribution',
            'communitiesList'
        ));
    }

    /**
     * Tampilkan halaman detail terpisah untuk satu akun pengguna.
     */
    public function show(User $user, UserLevelService $levelService, StreakService $streakService)
    {
        $tz = config('app.timezone', 'Asia/Jakarta');

        $user->load([
            'joinedCommunities' => function ($q) {
                $q->select(
                    'communities.id',
                    'communities.name',
                    'communities.slug',
                    'communities.sport_category',
                    'communities.city',
                    'communities.is_active'
                );
            },
            'ownedCommunities' => function ($q) {
                $q->select(
                    'communities.id',
                    'communities.owner_id',
                    'communities.name',
                    'communities.slug',
                    'communities.sport_category',
                    'communities.city',
                    'communities.cover_image',
                    'communities.verification_status',
                    'communities.verification_type',
                    'communities.verified_at',
                    'communities.is_active',
                    'communities.members_count',
                    'communities.followers_count',
                    'communities.suspended_reason',
                    'communities.suspended_at',
                    'communities.created_at'
                )->withCount([
                    'members as active_members_count' => fn ($m) => $m->where('status', 'active'),
                    'followers as actual_followers_count',
                ]);
            },
            'participants' => function ($q) {
                $q->with('participatable')
                    ->latest('registered_at')
                    ->limit(50);
            },
        ])->loadCount([
            'joinedCommunities',
            'ownedCommunities',
            'participants',
            'pointsHistories',
        ]);

        $ownedIds = $user->ownedCommunities->pluck('id')->all();
        $communityRevenues = [];
        if ($ownedIds !== []) {
            $communityRevenues = Payment::query()
                ->join('participants', 'participants.id', '=', 'payments.participant_id')
                ->join('events', function ($join) {
                    $join->on('events.id', '=', 'participants.participatable_id')
                        ->where('participants.participatable_type', '=', Event::class);
                })
                ->whereIn('events.community_id', $ownedIds)
                ->where('payments.purpose', Payment::PURPOSE_EVENT_REGISTRATION)
                ->where('payments.status', Payment::STATUS_APPROVED)
                ->groupBy('events.community_id')
                ->selectRaw('events.community_id, COALESCE(SUM(payments.amount), 0) as total_revenue')
                ->pluck('total_revenue', 'events.community_id')
                ->map(fn ($v) => (float) $v)
                ->all();
        }
        $totalOwnerRevenue = array_sum($communityRevenues);

        $levelProgress = $levelService->progress($user);
        $streakSummary = $streakService->summary($user);

        $pointsHistoryItems = PointsHistory::query()
            ->where('user_id', $user->id)
            ->with('pointable')
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(function (PointsHistory $item) use ($tz) {
                $pointableTitle = $item->pointable?->title ?? null;

                return [
                    'id' => $item->id,
                    'points' => (int) $item->points,
                    'source' => $item->source ?: 'Aktivitas',
                    'description' => $item->description ?: ($pointableTitle ? "Poin dari {$pointableTitle}" : 'Perolehan poin aktivitas'),
                    'activity_title' => $pointableTitle,
                    'balance_after' => $item->balance_after !== null ? (int) $item->balance_after : null,
                    'date_label' => $item->created_at ? $item->created_at->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB' : '-',
                ];
            })
            ->values();

        $streakQrHistoryItems = Attendance::query()
            ->whereHas('participant', fn ($q) => $q->where('user_id', $user->id))
            ->with(['participant.participatable.community'])
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (Attendance $att) use ($tz) {
                $participatable = $att->participant?->participatable;
                $isEvent = $participatable instanceof Event;
                $kind = $isEvent ? 'Event' : ($participatable instanceof Schedule ? 'Jadwal' : 'Aktivitas');

                return [
                    'id' => $att->id,
                    'title' => $participatable?->title ?? ('Aktivitas #' . ($att->participant?->participatable_id ?? $att->id)),
                    'kind' => $kind,
                    'community' => $participatable?->community?->name ?? '-',
                    'method' => $att->method ? strtoupper((string) $att->method) : 'QR',
                    'streak_enabled' => $participatable instanceof Schedule ? (bool) $participatable->streak_enabled : false,
                    'date_label' => $att->check_in_at ? $att->check_in_at->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB' : '-',
                ];
            })
            ->values();

        $participationItems = $user->participants
            ->map(function ($p) use ($tz) {
                $participatable = $p->participatable;
                $kind = $participatable instanceof Event ? 'Event' : ($participatable instanceof Schedule ? 'Jadwal' : 'Aktivitas');

                return [
                    'id' => $p->id,
                    'title' => $participatable?->title ?? ('Aktivitas #' . $p->participatable_id),
                    'kind' => $kind,
                    'status' => strtoupper((string) $p->status),
                    'date_label' => $p->registered_at ? \Carbon\Carbon::parse($p->registered_at)->timezone($tz)->translatedFormat('d M Y, H:i') . ' WIB' : '-',
                ];
            })
            ->values();

        $canManageSuspension = ! $user->isAdmin() && $user->id !== Auth::id();

        return view('admin.users.show', compact(
            'user',
            'canManageSuspension',
            'communityRevenues',
            'totalOwnerRevenue',
            'levelProgress',
            'streakSummary',
            'pointsHistoryItems',
            'streakQrHistoryItems',
            'participationItems'
        ));
    }

    /**
     * Toggle status aktif/nonaktif akun pengguna.
     */
    public function toggleStatus(Request $request, $id, SuspensionService $suspensionService)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun yang sedang digunakan saat ini.');
        }

        if ($user->isAdmin()) {
            return back()->with('error', 'Akun administrator tidak dapat ditangguhkan.');
        }

        if (! $user->is_active) {
            $suspensionService->activateUser($user, Auth::user());

            return back()->with('success', "Status akun '{$user->name}' berhasil diaktifkan kembali.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penangguhan wajib diisi.',
            'reason.min' => 'Alasan penangguhan minimal 10 karakter.',
            'reason.max' => 'Alasan penangguhan maksimal 1000 karakter.',
        ]);

        try {
            $suspensionService->suspendUser($user, $validated['reason'], Auth::user());
        } catch (DomainException | InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Status akun '{$user->name}' berhasil dinonaktifkan sementara.");
    }

    /**
     * Tangguhkan akun pengguna dengan alasan wajib.
     */
    public function suspend(Request $request, User $user, SuspensionService $suspensionService)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penangguhan wajib diisi.',
            'reason.min' => 'Alasan penangguhan minimal 10 karakter.',
            'reason.max' => 'Alasan penangguhan maksimal 1000 karakter.',
        ]);

        try {
            $suspensionService->suspendUser($user, $validated['reason'], Auth::user());
        } catch (DomainException | InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Akun '{$user->name}' berhasil ditangguhkan.");
    }

    /**
     * Aktifkan kembali akun pengguna.
     */
    public function activate(User $user, SuspensionService $suspensionService)
    {
        $suspensionService->activateUser($user, Auth::user());

        return back()->with('success', "Akun '{$user->name}' berhasil diaktifkan kembali.");
    }
}

