<?php

namespace App\Http\Controllers\PenyediaKomunitas;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
}
