<?php

namespace App\Http\Controllers;

use App\Models\Report;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReportEvidenceController extends Controller
{
    /**
     * Tampilkan foto bukti laporan secara aman hanya untuk Admin atau Pelapor.
     */
    public function show(Report $report, int $index)
    {
        $viewer = request()->user();
        $isAdmin = $viewer && $viewer->isAdmin();
        $isReporter = $viewer && (int) $report->reporter_id === (int) $viewer->id;

        abort_unless($isAdmin || $isReporter, 403);

        $evidenceImages = $report->evidence_images;
        if (is_string($evidenceImages)) {
            $decoded = json_decode($evidenceImages, true);
            $evidenceImages = is_array($decoded) ? $decoded : (filled($evidenceImages) ? [$evidenceImages] : []);
        }

        if (!is_array($evidenceImages) || !array_key_exists($index, $evidenceImages)) {
            abort(404);
        }

        $path = $evidenceImages[$index];
        if (!is_string($path) || $path === '') {
            abort(404);
        }

        $normalizedPath = str_replace('\\', '/', ltrim($path, '/'));
        if (Str::contains($normalizedPath, '..') || !Str::startsWith($normalizedPath, 'reports/evidence/')) {
            abort(404);
        }

        $preferredDisk = config('filesystems.disks.r2_private') ? 'r2_private' : 'local';
        $disk = Storage::disk($preferredDisk);
        if (!$disk->exists($normalizedPath)) {
            if ($preferredDisk !== 'local' && Storage::disk('local')->exists($normalizedPath)) {
                $disk = Storage::disk('local');
            } else {
                abort(404);
            }
        }

        $mimeType = $disk->mimeType($normalizedPath) ?: 'application/octet-stream';
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            abort(404);
        }

        $stream = $disk->readStream($normalizedPath);
        if (!is_resource($stream)) {
            abort(404);
        }

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="bukti-laporan"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
