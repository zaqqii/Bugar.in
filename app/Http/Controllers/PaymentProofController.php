<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Support\Facades\Storage;

class PaymentProofController extends Controller
{
    public function show(Payment $payment, PaymentService $payments)
    {
        $viewer = request()->user();
        abort_unless($viewer && $payments->canViewProof($payment, $viewer), 403);

        $path = $payment->proof_path;
        $expectedPrefix = 'payments/' . $payment->getKey() . '/';
        if (!$path || !str_starts_with($path, $expectedPrefix)) {
            abort(404);
        }

        $disk = Storage::disk('r2_private');
        if (!$disk->exists($path)) {
            abort(404);
        }

        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            abort(404);
        }

        $stream = $disk->readStream($path);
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
            'Content-Disposition' => 'inline; filename="bukti-transfer"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
