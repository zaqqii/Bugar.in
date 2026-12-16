<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Report;
use App\Models\Schedule;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Tampilkan halaman utama Console Admin dengan data operasional dinamis.
     */
    public function index()
    {
        // 1. Agregasi Metrik & KPI Platform
        $stats = [
            'total_users' => User::where('role', 'user')->count(),
            'active_users' => User::where('role', 'user')->where('is_active', true)->count(),
            'suspended_users' => User::where('role', 'user')->where('is_active', false)->count(),
            'new_users_this_month' => User::where('role', 'user')
                ->where('created_at', '>=', now()->startOfMonth())
                ->count(),
            'total_community_owners' => User::where('role', 'community_owner')->count(),
            'total_communities' => Community::count(),
            'active_communities' => Community::where('is_active', true)->count(),
            'suspended_communities' => Community::where('is_active', false)->count(),
            'verified_communities' => Community::where('verification_status', 'verified')->count(),
            'pending_verifications' => Community::where('verification_status', 'pending')->count(),
            'rejected_or_revoked_communities' => Community::whereIn('verification_status', ['rejected', 'suspended'])->count(),
            'total_events' => Event::count(),
            'active_events' => Event::whereIn('status', ['published', 'ongoing'])->count(),
            'total_schedules' => Schedule::count(),
            'total_participations' => Participant::count(),
            'reports_total' => Report::count(),
            'reports_pending' => Report::where('status', 'pending')->count(),
            'reports_reviewed' => Report::where('status', 'reviewed')->count(),
            'reports_resolved' => Report::whereIn('status', ['resolved', 'dismissed'])->count(),
        ];

        // 2. Tren Pertumbuhan 6 Bulan Terakhir (Pengguna, Komunitas, Partisipasi)
        $monthlyAnalytics = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = now()->startOfMonth()->subMonths($i);
            $monthEnd = $monthStart->copy()->endOfMonth();

            $monthlyAnalytics[] = [
                'label' => $monthStart->translatedFormat('M Y'),
                'short' => $monthStart->translatedFormat('M'),
                'users' => User::where('role', 'user')
                    ->whereBetween('created_at', [$monthStart, $monthEnd])
                    ->count(),
                'communities' => Community::whereBetween('created_at', [$monthStart, $monthEnd])
                    ->count(),
                'participations' => Participant::whereBetween('created_at', [$monthStart, $monthEnd])
                    ->count(),
                'events' => Event::whereBetween('created_at', [$monthStart, $monthEnd])
                    ->count(),
            ];
        }

        // 3. Distribusi Cabang Olahraga Terpopuler
        $sportDistribution = Community::selectRaw('sport_category, count(*) as count')
            ->groupBy('sport_category')
            ->orderByDesc('count')
            ->take(6)
            ->get();

        // 4. Audit Log / Recent Activity Awal
        $auditLogs = AuditLog::with(['user', 'auditable'])
            ->latest()
            ->paginate(6);

        return view('admin.dashboard', compact(
            'stats',
            'monthlyAnalytics',
            'sportDistribution',
            'auditLogs'
        ));
    }

    /**
     * Setujui verifikasi komunitas (Quick Action Admin).
     */
    public function approveVerification($id)
    {
        $community = Community::findOrFail($id);

        if ($community->verification_type === 'paid') {
            return redirect()->route('admin.verifications.index')
                ->with('error', 'Pengajuan berbayar hanya dapat disetujui setelah bukti transfer diperiksa melalui antrean verifikasi pembayaran.');
        }

        if ($community->verification_type !== 'free_followers') {
            return redirect()->route('admin.verifications.index')
                ->with('error', 'Jenis pengajuan verifikasi tidak dikenali. Periksa pengajuan melalui antrean verifikasi admin.');
        }

        $oldStatus = $community->verification_status;

        $community->verification_status = 'verified';
        $community->verified_at = now();
        $community->rejection_reason = null;
        $community->save();

        // Audit Log
        AuditLogger::record('community.verified', $community, ['status' => $oldStatus], ['status' => 'verified']);

        return back()->with('success', "Verifikasi untuk komunitas '{$community->name}' berhasil disetujui.");
    }

    /**
     * Tolak verifikasi komunitas (Quick Action Admin).
     */
    public function rejectVerification(Request $request, $id)
    {
        $community = Community::findOrFail($id);

        if ($community->verification_type === 'paid') {
            return redirect()->route('admin.verifications.index')
                ->with('error', 'Pengajuan berbayar hanya dapat ditolak setelah bukti transfer diperiksa melalui antrean verifikasi pembayaran.');
        }

        if ($community->verification_type !== 'free_followers') {
            return redirect()->route('admin.verifications.index')
                ->with('error', 'Jenis pengajuan verifikasi tidak dikenali. Periksa pengajuan melalui antrean verifikasi admin.');
        }

        $oldStatus = $community->verification_status;
        $reason = $request->input('reason', 'Informasi profil atau dokumen komunitas belum memenuhi standar regulasi.');

        $community->verification_status = 'rejected';
        $community->rejection_reason = $reason;
        $community->save();

        // Audit Log
        AuditLogger::record('community.rejected', $community, ['status' => $oldStatus], ['status' => 'rejected', 'reason' => $reason]);

        return back()->with('success', "Pengajuan verifikasi komunitas '{$community->name}' telah ditolak.");
    }

    /**
     * Toggle status aktif komunitas.
     */
    public function toggleCommunityStatus(Request $request, $id, \App\Services\SuspensionService $suspensionService)
    {
        $community = Community::findOrFail($id);

        if (! $community->is_active) {
            $suspensionService->activateCommunity($community, auth()->user());

            return back()->with('success', "Status komunitas '{$community->name}' berhasil diaktifkan kembali.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penangguhan wajib diisi.',
            'reason.min' => 'Alasan penangguhan minimal 10 karakter.',
            'reason.max' => 'Alasan penangguhan maksimal 1000 karakter.',
        ]);

        try {
            $suspensionService->suspendCommunity($community, $validated['reason'], auth()->user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Status komunitas '{$community->name}' berhasil dinonaktifkan sementara.");
    }
}

