<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use App\Models\UserAnnouncement;
use App\Services\AuditLogger;
use App\Services\SuspensionService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class ReportController extends Controller
{
    /**
     * Label peran pengguna untuk tampilan panel admin.
     */
    private const ROLE_LABELS = [
        'admin' => 'Administrator',
        'community_owner' => 'Penyedia komunitas',
        'user' => 'Pengguna',
    ];

    /**
     * Pemetaan dasar tipe entitas terlapor yang dikenal.
     */
    private const BASE_TARGET_TYPES = [
        Community::class => ['key' => 'community', 'label' => 'Komunitas'],
        User::class => ['key' => 'user', 'label' => 'Pengguna'],
    ];

    /**
     * Susun daftar filter tipe entitas terlapor secara dinamis dari skema dan data laporan.
     *
     * @return array<string, array{label: string, class: class-string}>
     */
    private function resolveTypeOptions(): array
    {
        $options = [];

        foreach (self::BASE_TARGET_TYPES as $fqcn => $meta) {
            $options[$meta['key']] = [
                'label' => $meta['label'],
                'class' => $fqcn,
            ];
        }

        $distinctTypes = Report::query()
            ->whereNotNull('reportable_type')
            ->distinct()
            ->pluck('reportable_type');

        foreach ($distinctTypes as $fqcn) {
            if (isset(self::BASE_TARGET_TYPES[$fqcn])) {
                continue;
            }

            $basename = class_basename($fqcn);
            $key = Str::snake($basename);
            $options[$key] = [
                'label' => $basename,
                'class' => $fqcn,
            ];
        }

        return $options;
    }

    /**
     * Ubah kode role menjadi label yang mudah dibaca admin.
     */
    private function formatRoleLabel(?string $role): string
    {
        if (! $role) {
            return 'Tidak diketahui';
        }

        return self::ROLE_LABELS[$role] ?? ucfirst(str_replace('_', ' ', $role));
    }

    /**
     * Terapkan perubahan status laporan beserta catatan moderasi dan audit log.
     */
    private function applyModerationStatus(
        Report $report,
        string $newStatus,
        ?string $actionNote = null,
        ?string $rejectionReason = null,
        ?string $adminNotes = null
    ): void {
        $oldStatus = $report->status;

        $report->status = $newStatus;
        $report->handled_by = Auth::id();
        $report->handled_at = in_array($newStatus, ['resolved', 'dismissed'], true) ? now() : null;

        if ($newStatus === 'dismissed' && filled($rejectionReason)) {
            $report->rejection_reason = trim((string) $rejectionReason);
        }

        if ($newStatus === 'resolved') {
            if (filled($adminNotes)) {
                $report->admin_notes = trim((string) $adminNotes);
            } elseif (blank($report->admin_notes)) {
                $report->admin_notes = 'Laporan Anda telah diverifikasi dan terbukti valid oleh tim moderasi Bugar.in. Tindakan tindak lanjut telah diterapkan terhadap pihak terlapor.';
            }
        }

        if (filled($actionNote)) {
            $entry = '[' . now()->format('Y-m-d H:i') . ']: ' . trim((string) $actionNote);
            $report->action_note = $report->action_note
                ? $report->action_note . "\n\n" . $entry
                : $entry;
        }

        $report->save();

        AuditLogger::record(
            'report.' . $newStatus,
            $report,
            ['status' => $oldStatus],
            array_filter([
                'status' => $newStatus,
                'action_note' => filled($actionNote) ? trim((string) $actionNote) : null,
                'rejection_reason' => $newStatus === 'dismissed' ? $report->rejection_reason : null,
                'admin_notes' => $newStatus === 'resolved' ? $report->admin_notes : null,
            ], static fn ($value) => $value !== null)
        );
    }

    /**
     * Tampilkan daftar seluruh laporan pengguna (Reports Index).
     * Paginasi maksimal 15 per halaman dengan eager loading.
     */
    public function index(Request $request)
    {
        $status = $request->query('status');
        $type = $request->query('type');
        $search = trim((string) $request->query('q', ''));
        $typeOptions = $this->resolveTypeOptions();

        $query = Report::with(['reporter', 'reportable', 'handler'])
            ->latest();

        // Filter status sesuai konstanta valid model Report
        if ($status && array_key_exists($status, Report::STATUS_LABELS)) {
            $query->where('status', $status);
        }

        // Filter jenis terlapor secara dinamis
        if ($type) {
            if (isset($typeOptions[$type])) {
                $query->where('reportable_type', $typeOptions[$type]['class']);
            } elseif (str_contains($type, '\\')) {
                $query->where('reportable_type', $type);
            }
        }

        // Pencarian sederhana berdasarkan alasan/deskripsi atau nama entitas terlapor
        if ($search !== '') {
            $needle = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $query->where(function ($subQuery) use ($needle) {
                $subQuery->whereRaw('LOWER(reason) LIKE ?', [$needle])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ?", [$needle])
                    ->orWhereHasMorph('reportable', [Community::class, User::class], function ($morphQuery) use ($needle) {
                        $morphQuery->whereRaw('LOWER(name) LIKE ?', [$needle]);
                    });
            });
        }

        $reports = $query->paginate(15)->withQueryString();

        $groupedCounts = Report::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'all' => (int) $groupedCounts->sum(),
            'pending' => (int) ($groupedCounts['pending'] ?? 0),
            'under_review' => (int) ($groupedCounts['under_review'] ?? 0),
            'resolved' => (int) ($groupedCounts['resolved'] ?? 0),
            'dismissed' => (int) ($groupedCounts['dismissed'] ?? 0),
        ];

        // Jika request via AJAX / SPA, kembalikan partial list tabel saja
        if ($request->ajax()) {
            return view('admin.reports._table', compact('reports'))->render();
        }

        return view('admin.reports.index', compact('reports', 'counts', 'status', 'type', 'search', 'typeOptions'));
    }

    /**
     * Tampilkan detail laporan tertentu.
     * Status otomatis, hanya maju, idempotent: membuka detail laporan pending -> under_review,
     * isi handled_by (handled_at hanya saat final). resolved/dismissed tidak berubah oleh pembukaan halaman.
     */
    public function show(Request $request, $id)
    {
        $report = Report::with(['reporter', 'reportable', 'handler'])->findOrFail($id);

        // Abaikan request prefetch dari browser (Purpose: prefetch / Sec-Purpose: prefetch)
        $isPrefetch = $request->header('Purpose') === 'prefetch'
            || $request->header('Sec-Purpose') === 'prefetch'
            || $request->header('X-Purpose') === 'preview';

        if (! $isPrefetch && $report->status === 'pending') {
            $report->status = 'under_review';
            $report->handled_by = Auth::id();
            $report->save();

            if (Auth::user()) {
                $report->setRelation('handler', Auth::user());
            }
        }

        $auditLogs = AuditLog::with('user')
            ->where(function ($query) use ($report) {
                $query->where(function ($sub) use ($report) {
                    $sub->where('auditable_type', Report::class)
                        ->where('auditable_id', $report->id);
                });

                if ($report->reportable_type && $report->reportable_id) {
                    $query->orWhere(function ($sub) use ($report) {
                        $sub->where('auditable_type', $report->reportable_type)
                            ->where('auditable_id', $report->reportable_id);
                    });
                }
            })
            ->latest()
            ->limit(10)
            ->get();

        $reporterRoleLabel = $this->formatRoleLabel($report->reporter?->role);
        $target = $report->reportable;
        $targetRoleLabel = $target instanceof User ? $this->formatRoleLabel($target->role) : null;
        $canToggleTargetStatus = $target instanceof Community
            || ($target instanceof User && ! $target->isAdmin() && $target->id !== Auth::id());

        $targetSuspendedAtLabel = null;
        if (($target instanceof Community || $target instanceof User) && ! $target->is_active && $target->suspended_at) {
            $targetSuspendedAtLabel = $target->suspended_at
                ->timezone(config('app.timezone', 'Asia/Jakarta'))
                ->translatedFormat('d M Y, H:i') . ' WIB';
        }

        $rawImages = $report->evidence_images;
        if (is_string($rawImages)) {
            $decoded = json_decode($rawImages, true);
            $rawImages = is_array($decoded) ? $decoded : (filled($rawImages) ? [$rawImages] : []);
        }

        $evidenceItems = [];
        if (is_iterable($rawImages)) {
            foreach ($rawImages as $index => $imgPath) {
                if (! is_string($imgPath) || trim($imgPath) === '') {
                    continue;
                }

                $evidenceItems[] = [
                    'index' => $index,
                    'name' => basename(str_replace('\\', '/', $imgPath)),
                    'url' => route('reports.evidence', [
                        'report' => $report->id,
                        'index' => $index,
                    ]),
                ];
            }
        }

        return view('admin.reports.show', compact(
            'report',
            'auditLogs',
            'reporterRoleLabel',
            'targetRoleLabel',
            'canToggleTargetStatus',
            'targetSuspendedAtLabel',
            'evidenceItems'
        ));
    }

    /**
     * Perbarui status laporan secara langsung oleh admin (rute admin.reports.update-status).
     * Status hanya boleh nilai valid dari Report::STATUS_LABELS.
     * Jika status diubah menjadi 'dismissed', rejection_reason wajib minimal 10 karakter.
     */
    public function updateStatus(Request $request, $id)
    {
        $report = Report::findOrFail($id);
        $validStatuses = array_keys(Report::STATUS_LABELS);

        $rules = [
            'status' => ['required', 'string', Rule::in($validStatuses)],
            'action_note' => ['nullable', 'string', 'max:1000'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
        ];

        if ($request->input('status') === 'dismissed') {
            $rules['rejection_reason'] = ['required', 'string', 'min:10', 'max:1000'];
        }

        $validated = $request->validate($rules, [
            'status.required' => 'Status laporan wajib dipilih.',
            'status.in' => 'Status laporan tidak valid.',
            'rejection_reason.required' => 'Alasan penolakan laporan wajib diisi saat laporan ditolak.',
            'rejection_reason.min' => 'Alasan penolakan minimal 10 karakter.',
            'rejection_reason.max' => 'Alasan penolakan maksimal 1000 karakter.',
            'action_note.max' => 'Catatan tindakan maksimal 1000 karakter.',
            'admin_notes.max' => 'Catatan admin maksimal 1000 karakter.',
        ]);

        $this->applyModerationStatus(
            $report,
            $validated['status'],
            $validated['action_note'] ?? null,
            $validated['rejection_reason'] ?? null,
            $validated['admin_notes'] ?? null
        );

        return back()->with('success', "Status laporan #{$report->id} berhasil diperbarui menjadi '{$report->status_label}'.");
    }

    /**
     * Tolak Laporan (Dismissed).
     */
    public function dismiss(Request $request, $id)
    {
        $report = Report::findOrFail($id);

        if (in_array($report->status, ['resolved', 'dismissed'], true)) {
            return back()->with('error', 'Laporan ini sudah berada dalam status final dan tidak dapat diubah lagi.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:10', 'max:1000'],
            'action_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan laporan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal 10 karakter.',
            'rejection_reason.max' => 'Alasan penolakan maksimal 1000 karakter.',
            'action_note.max' => 'Catatan tindakan maksimal 1000 karakter.',
        ]);

        $this->applyModerationStatus(
            $report,
            'dismissed',
            $validated['action_note'] ?? null,
            $validated['rejection_reason'],
            null
        );

        return back()->with('success', "Laporan #{$report->id} berhasil ditolak.");
    }

    /**
     * Selesaikan Laporan (Resolved / Disetujui Admin).
     */
    public function resolve(Request $request, $id)
    {
        $report = Report::findOrFail($id);

        if (in_array($report->status, ['resolved', 'dismissed'], true)) {
            return back()->with('error', 'Laporan ini sudah berada dalam status final dan tidak dapat diubah lagi.');
        }

        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:1000'],
            'action_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'admin_notes.max' => 'Catatan admin maksimal 1000 karakter.',
            'action_note.max' => 'Catatan tindakan maksimal 1000 karakter.',
        ]);

        $this->applyModerationStatus(
            $report,
            'resolved',
            $validated['action_note'] ?? null,
            null,
            $validated['admin_notes'] ?? null
        );

        return back()->with('success', "Laporan #{$report->id} berhasil disetujui dan diselesaikan.");
    }

    /**
     * Berikan Peringatan Resmi ke Komunitas Terlapor.
     * Hanya berlaku untuk laporan komunitas yang sudah disetujui/resolved.
     */
    public function warnCommunity(Request $request, $id)
    {
        $report = Report::with('reportable')->findOrFail($id);

        if (class_basename($report->reportable_type) !== 'Community' || ! $report->reportable) {
            return back()->with('error', 'Peringatan komunitas hanya dapat dikirim untuk laporan terhadap entitas komunitas.');
        }

        if ($report->status !== 'resolved') {
            return back()->with('error', 'Peringatan ke komunitas hanya dapat dikirimkan jika laporan telah disetujui oleh admin.');
        }

        $validated = $request->validate([
            'warning_message' => ['nullable', 'string', 'max:1000'],
        ], [
            'warning_message.max' => 'Pesan peringatan maksimal 1000 karakter.',
        ]);

        $community = $report->reportable;
        $defaultWarning = "Peringatan resmi dari tim moderasi Bugar.in: Komunitas '{$community->name}' telah terbukti melanggar ketentuan platform pada laporan #{$report->id} (alasan: {$report->reason}). Harap segera memperbaiki aktivitas komunitas dan mematuhi aturan platform. Jika pelanggaran berulang, komunitas akan dinonaktifkan secara sepihak.";

        $customWarning = $validated['warning_message'] ?? null;
        $finalWarningMessage = filled($customWarning) ? trim((string) $customWarning) : $defaultWarning;

        $report->action_note = ($report->action_note ? $report->action_note . "\n\n" : '')
            . '[' . now()->format('Y-m-d H:i') . ' Peringatan Resmi]: ' . $finalWarningMessage;
        $report->save();

        if ($community->owner_id) {
            UserAnnouncement::create([
                'user_id' => $community->owner_id,
                'type' => 'announcement',
                'title' => 'Peringatan resmi moderasi: ' . $community->name,
                'body' => $finalWarningMessage,
                'data' => [
                    'report_id' => $report->id,
                    'community_id' => $community->id,
                    'reason' => $report->reason,
                ],
                'notifiable_type' => Community::class,
                'notifiable_id' => $community->id,
            ]);
        }

        AuditLogger::record('community.warned', $community, null, [
            'report_id' => $report->id,
            'warning' => $finalWarningMessage,
        ]);

        return back()->with('success', "Peringatan resmi berhasil dikirimkan ke komunitas '{$community->name}'.");
    }

    /**
     * Pastikan laporan (bila disertakan) sudah berstatus 'resolved' sebelum sanksi lanjutan.
     */
    private function guardResolvedReportContext(Request $request): ?string
    {
        $reportId = $request->input('report_id');
        if (! $reportId) {
            return null;
        }

        $report = Report::find($reportId);
        if ($report && $report->status !== 'resolved') {
            return 'Tindakan penonaktifan hanya dapat dilakukan setelah laporan disetujui oleh admin.';
        }

        return null;
    }

    private function reportContextRedirect(Request $request, string $reportableType, int $reportableId)
    {
        $report = $request->filled('report_id')
            ? Report::query()
                ->whereKey($request->input('report_id'))
                ->where('reportable_type', $reportableType)
                ->where('reportable_id', $reportableId)
                ->first()
            : null;

        return $report
            ? redirect()->route('admin.reports.show', $report->getKey())
            : back();
    }

    /**
     * Tindakan lanjutan: Penonaktifan/aktivasi komunitas dari detail laporan via SuspensionService.
     */
    public function toggleCommunityStatus(Request $request, $communityId, SuspensionService $suspensionService)
    {
        if ($error = $this->guardResolvedReportContext($request)) {
            return $this->reportContextRedirect($request, Community::class, (int) $communityId)->with('error', $error);
        }

        $community = Community::findOrFail($communityId);

        if (! $community->is_active) {
            $suspensionService->activateCommunity($community, Auth::user());

            return $this->reportContextRedirect($request, Community::class, (int) $communityId)
                ->with('success', "Komunitas '{$community->name}' berhasil diaktifkan kembali.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penonaktifan komunitas wajib diisi.',
            'reason.min' => 'Alasan penonaktifan minimal 10 karakter.',
            'reason.max' => 'Alasan penonaktifan maksimal 1000 karakter.',
        ]);

        try {
            $suspensionService->suspendCommunity($community, $validated['reason'], Auth::user());
        } catch (DomainException | InvalidArgumentException $e) {
            return $this->reportContextRedirect($request, Community::class, (int) $communityId)
                ->with('error', $e->getMessage());
        }

        return $this->reportContextRedirect($request, Community::class, (int) $communityId)
            ->with('success', "Komunitas '{$community->name}' berhasil dinonaktifkan sementara.");
    }

    /**
     * Tindakan lanjutan: Penonaktifan/aktivasi akun pengguna terlapor via SuspensionService.
     * Admin tidak dapat menangguhkan dirinya sendiri maupun sesama administrator.
     */
    public function toggleUserStatus(Request $request, $userId, SuspensionService $suspensionService)
    {
        if ($error = $this->guardResolvedReportContext($request)) {
            return back()->with('error', $error);
        }

        $user = User::findOrFail($userId);

        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun yang sedang digunakan saat ini.');
        }

        if ($user->isAdmin()) {
            return back()->with('error', 'Akun administrator tidak dapat ditangguhkan.');
        }

        if (! $user->is_active) {
            $suspensionService->activateUser($user, Auth::user());

            return back()->with('success', "Akun '{$user->name}' berhasil diaktifkan kembali.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penonaktifan akun pengguna wajib diisi.',
            'reason.min' => 'Alasan penonaktifan minimal 10 karakter.',
            'reason.max' => 'Alasan penonaktifan maksimal 1000 karakter.',
        ]);

        try {
            $suspensionService->suspendUser($user, $validated['reason'], Auth::user());
        } catch (DomainException | InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Akun '{$user->name}' berhasil dinonaktifkan sementara.");
    }
}
