<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Services\SuspensionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommunityManagementController extends Controller
{
    /**
     * 1. Halaman daftar semua komunitas:
     * Cari (nama), filter (status verifikasi, aktif/nonaktif, cabang olahraga), paginasi.
     */
    public function index(Request $request)
    {
        $query = Community::with('owner:id,name,email');

        // 1. Filter Pencarian Nama Komunitas
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        // 2. Filter Status Verifikasi
        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->verification_status);
        }

        // 3. Filter Status Operasional (is_active: 1 atau 0)
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        // 4. Filter Cabang Olahraga
        if ($request->filled('sport_category')) {
            $query->where('sport_category', $request->sport_category);
        }

        $communities = $query->latest()->paginate(10)->withQueryString();
        $sportCategories = Community::distinct()->pluck('sport_category');

        // Hitung ringkasan statistik untuk kartu di bagian atas header
        $stats = [
            'total'     => Community::count(),
            'verified'  => Community::where('verification_status', 'verified')->count(),
            'suspended' => Community::where('verification_status', 'suspended')->count(),
            'inactive'  => Community::where('is_active', false)->count(),
        ];

        // Jika request datang dari AJAX (filter / paginasi tabel), kembalikan partial table
        if ($request->ajax()) {
            return view('admin.communities.partials.table', compact('communities'));
        }

        return view('admin.communities.index', compact('communities', 'sportCategories', 'stats'));
    }

    /**
     * 2. Halaman detail komunitas:
     * Pemilik, jumlah pengikut & anggota, jumlah jadwal & event, status.
     */
    public function show(Community $community)
    {
        $community->load([
            'owner',
            'schedules' => fn ($q) => $q->latest('date')->limit(50),
            'events'    => fn ($q) => $q->latest('event_date')->limit(50),
        ])->loadCount(['schedules', 'events']);

        return view('admin.communities.show', compact('community'));
    }

    /**
     * 3a. Aksi: Aktifkan / Nonaktifkan komunitas
     */
    public function toggleActive(Request $request, Community $community, SuspensionService $suspensionService)
    {
        if (! $community->is_active) {
            $suspensionService->activateCommunity($community, Auth::user());

            return back()->with('success', "Komunitas \"{$community->name}\" berhasil diaktifkan kembali.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penangguhan wajib diisi.',
            'reason.min' => 'Alasan penangguhan minimal 10 karakter.',
            'reason.max' => 'Alasan penangguhan maksimal 1000 karakter.',
        ]);

        try {
            $suspensionService->suspendCommunity($community, $validated['reason'], Auth::user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Komunitas \"{$community->name}\" berhasil dinonaktifkan.");
    }

    /**
     * Tangguhkan komunitas dengan alasan wajib.
     */
    public function suspend(Request $request, Community $community, SuspensionService $suspensionService)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penangguhan wajib diisi.',
            'reason.min' => 'Alasan penangguhan minimal 10 karakter.',
            'reason.max' => 'Alasan penangguhan maksimal 1000 karakter.',
        ]);

        try {
            $suspensionService->suspendCommunity($community, $validated['reason'], Auth::user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Komunitas \"{$community->name}\" berhasil ditangguhkan.");
    }

    /**
     * Aktifkan kembali komunitas yang ditangguhkan.
     */
    public function activate(Community $community, SuspensionService $suspensionService)
    {
        $suspensionService->activateCommunity($community, Auth::user());

        return back()->with('success', "Komunitas \"{$community->name}\" berhasil diaktifkan kembali.");
    }

    /**
     * 3b. Aksi: Cabut verifikasi (status menjadi 'suspended', alasan wajib)
     * Pencabutan otomatis menghentikan poin event & streak baru saat check-in.
     */
    public function revokeVerification(Request $request, Community $community)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan pencabutan verifikasi wajib diisi.',
            'reason.min'      => 'Alasan pencabutan minimal 10 karakter agar jelas bagi pemilik komunitas.',
        ]);

        if ($community->verification_status !== 'verified') {
            return back()->with('error', 'Hanya komunitas berstatus Terverifikasi (verified) yang dapat dicabut verifikasinya.');
        }

        $oldValues = [
            'verification_status' => $community->verification_status,
            'verified_at'         => $community->verified_at,
            'rejection_reason'    => $community->rejection_reason,
        ];

        DB::transaction(function () use ($community, $validated, $oldValues, $request) {
            // Set status ke 'suspended' (sesuai ENUM di database.md) dan simpan alasan ke rejection_reason
            $community->verification_status = 'suspended';
            $community->rejection_reason    = $validated['reason'];
            $community->verified_at         = null;
            $community->save();

            // Catat ke audit_logs
            DB::table('audit_logs')->insert([
                'user_id'        => Auth::id(),
                'action'         => 'community.verification_revoked',
                'auditable_type' => 'community',
                'auditable_id'   => $community->id,
                'old_values'     => json_encode($oldValues),
                'new_values'     => json_encode([
                    'verification_status' => 'suspended',
                    'rejection_reason'    => $validated['reason'],
                ]),
                'ip_address'     => $request->ip(),
                'user_agent'     => substr((string) $request->userAgent(), 0, 255),
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        });

        return back()->with('success', "Verifikasi komunitas \"{$community->name}\" telah dicabut (Suspended). Poin event dan streak baru otomatis dihentikan saat check-in.");
    }
}