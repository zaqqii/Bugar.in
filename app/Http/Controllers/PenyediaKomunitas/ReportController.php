<?php

namespace App\Http\Controllers\PenyediaKomunitas;

use App\Http\Controllers\Controller;
use App\Http\Controllers\User\ReportController as UserReportController;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Report;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /**
     * Dapatkan komunitas milik penyedia login saat ini
     */
    protected function getOwnedCommunity(): Community
    {
        return Community::where('owner_id', Auth::id())->firstOrFail();
    }

    /**
     * Pastikan user target memiliki data peserta pada jadwal atau event milik komunitas
     */
    protected function isParticipantInCommunity(int $userId, int $communityId): bool
    {
        return Participant::where('user_id', $userId)
            ->where(function ($query) use ($communityId) {
                $query->where(function ($q) use ($communityId) {
                    $q->where('participatable_type', Schedule::class)
                        ->whereIn('participatable_id', function ($sub) use ($communityId) {
                            $sub->select('id')
                                ->from('schedules')
                                ->where('community_id', $communityId);
                        });
                })->orWhere(function ($q) use ($communityId) {
                    $q->where('participatable_type', Event::class)
                        ->whereIn('participatable_id', function ($sub) use ($communityId) {
                            $sub->select('id')
                                ->from('events')
                                ->where('community_id', $communityId);
                        });
                });
            })
            ->exists();
    }

    /**
     * Daftar laporan anggota di komunitas milik penyedia (tanpa identitas pelapor dan bukti)
     */
    public function index(Request $request)
    {
        $community = $this->getOwnedCommunity();
        $status = $request->query('status');

        $query = Report::with(['reportable'])
            ->where('community_id', $community->id)
            ->where('reportable_type', User::class)
            ->latest();

        if ($status && in_array($status, ['pending', 'under_review', 'resolved', 'dismissed'])) {
            $query->where('status', $status);
        }

        $reports = $query->paginate(10)->withQueryString();

        $counts = [
            'all' => Report::where('community_id', $community->id)->where('reportable_type', User::class)->count(),
            'pending' => Report::where('community_id', $community->id)->where('reportable_type', User::class)->where('status', 'pending')->count(),
            'under_review' => Report::where('community_id', $community->id)->where('reportable_type', User::class)->where('status', 'under_review')->count(),
            'resolved' => Report::where('community_id', $community->id)->where('reportable_type', User::class)->where('status', 'resolved')->count(),
            'dismissed' => Report::where('community_id', $community->id)->where('reportable_type', User::class)->where('status', 'dismissed')->count(),
        ];

        if ($request->ajax()) {
            return view('penyedia-komunitas.laporan._table', compact('reports', 'community'))->render();
        }

        return view('penyedia-komunitas.laporan.index', compact('reports', 'counts', 'status', 'community'));
    }

    /**
     * Detail laporan anggota (read-only: tanpa identitas pelapor, bukti, dan ubah status)
     */
    public function show($id)
    {
        $community = $this->getOwnedCommunity();

        $report = Report::with(['reportable'])
            ->where('community_id', $community->id)
            ->where('reportable_type', User::class)
            ->findOrFail($id);

        return view('penyedia-komunitas.laporan.show', compact('report', 'community'));
    }

    /**
     * Buat laporan terhadap peserta di komunitas milik penyedia
     */
    public function storeParticipant(Request $request, $userId)
    {
        $community = $this->getOwnedCommunity();
        $reportedUser = User::findOrFail($userId);

        // Tidak boleh melaporkan diri sendiri
        if ((int) $reportedUser->id === (int) Auth::id()) {
            abort(403, 'Anda tidak dapat melaporkan akun Anda sendiri.');
        }

        // Hanya boleh melaporkan peserta yang terdaftar pada jadwal atau event komunitas milik penyedia
        if (! $this->isParticipantInCommunity((int) $reportedUser->id, (int) $community->id)) {
            abort(403, 'Pengguna bukan peserta pada jadwal atau event komunitas Anda.');
        }

        // Maksimal 1 laporan terbuka (pending / under_review) per pasangan pelapor & terlapor di komunitas yang sama
        $hasOpenReport = Report::where('reporter_id', Auth::id())
            ->where('reportable_type', User::class)
            ->where('reportable_id', $reportedUser->id)
            ->where('community_id', $community->id)
            ->whereIn('status', ['pending', 'under_review'])
            ->exists();

        if ($hasOpenReport) {
            return back()
                ->withInput()
                ->withErrors(['report' => 'Sudah ada laporan terbuka untuk peserta ini pada komunitas Anda.']);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255', Rule::in(UserReportController::USER_REASONS)],
            'description' => ['required', 'string', 'min:15', 'max:1500'],
            'evidence_url' => ['nullable', 'url', 'max:500'],
            'evidence_images' => ['nullable', 'array', 'max:5'],
            'evidence_images.*' => ['file', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'reason.required' => 'Pilih kategori alasan pelaporan.',
            'reason.in' => 'Alasan pelaporan tidak termasuk dalam daftar yang valid.',
            'description.required' => 'Deskripsi kronologi laporan wajib diisi.',
            'description.min' => 'Deskripsi minimal 15 karakter.',
            'description.max' => 'Deskripsi maksimal 1500 karakter.',
            'evidence_images.max' => 'Maksimal 5 file bukti yang diizinkan.',
            'evidence_images.*.mimes' => 'Format bukti harus jpeg, png, jpg, atau webp.',
            'evidence_images.*.max' => 'Ukuran setiap file bukti maksimal 2 MB.',
        ]);

        $uploadedImages = [];
        if ($request->hasFile('evidence_images')) {
            $disk = config('filesystems.disks.r2_private') ? 'r2_private' : 'local';
            foreach ($request->file('evidence_images') as $file) {
                $path = $file->store('reports/evidence', $disk);
                if ($path) {
                    $uploadedImages[] = $path;
                }
            }
        }

        $report = new Report();
        $report->reporter_id = Auth::id();
        $report->reportable_type = User::class;
        $report->reportable_id = $reportedUser->id;
        // community_id wajib diisi oleh aplikasi, bukan dari input request
        $report->community_id = $community->id;
        $report->reason = $validated['reason'];
        $report->description = $validated['description'];
        $report->evidence = $validated['evidence_url'] ?? null;
        if (! empty($uploadedImages)) {
            $report->evidence_images = $uploadedImages;
        }
        $report->status = 'pending';
        $report->save();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Laporan peserta berhasil dikirim.',
                'report_id' => $report->id,
                'community_id' => $report->community_id,
                'status' => $report->status,
            ], 201);
        }

        return redirect()
            ->route('penyedia-komunitas.laporan.index')
            ->with('success', 'Laporan terhadap peserta berhasil dikirim.');
    }
}