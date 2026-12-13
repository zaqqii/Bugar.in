<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function show(Request $request, Participant $participant, PaymentService $payments)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'user', 403);
        abort_unless((int) $participant->user_id === (int) $user->getKey(), 404);

        $event = $participant->participatable;
        abort_unless($event instanceof Event && (float) $event->registration_fee > 0, 404);

        $payment = $participant->status === 'waiting_payment'
            ? $payments->forParticipant($participant)
            : null;

        // Pembayaran yang sudah disetujui mengubah status peserta menjadi registered.
        // Ambil riwayat pembayaran milik peserta tersebut agar status "lunas" tetap terlihat.
        if (!$payment) {
            $payment = $participant->payments()
                ->where('purpose', Payment::PURPOSE_EVENT_REGISTRATION)
                ->latest('id')
                ->first();
        }

        abort_unless($payment && $payment->purpose === Payment::PURPOSE_EVENT_REGISTRATION, 404);

        $payment = $payments->expireIfDue($payment);
        $participant->refresh();
        $event->refresh();

        $maxAttempts = (int) config('payment.max_proof_attempts', 3);
        $canUpload = $participant->status === 'waiting_payment'
            && in_array($payment->status, [Payment::STATUS_AWAITING_PROOF, Payment::STATUS_REJECTED], true)
            && (int) $payment->proof_attempts < $maxAttempts
            && (!$payment->expires_at || now()->lt($payment->expires_at));

        $reviewDeadlineAt = $payment->reviewDeadlineAt();
        $reviewSlaExpired = $payment->status === Payment::STATUS_PROOF_UPLOADED && $payment->isReviewSlaExpired();
        $eventFull = $event->isFull();
        $canRejoin = $participant->status === 'cancelled'
            && !$eventFull
            && $event->status === 'published'
            && $event->is_active
            && !$event->isFinished();

        $statusNotice = null;
        if ($payment->status === Payment::STATUS_EXPIRED) {
            $statusNotice = 'Waktu pembayaran habis, slot sudah dilepas.';
            if ($eventFull) {
                $statusNotice .= ' Slot sudah terpenuhi.';
            } elseif ($canRejoin) {
                $statusNotice .= ' Slot masih tersedia, Anda dapat mendaftar kembali.';
            }
        } elseif ($payment->status === Payment::STATUS_PROOF_UPLOADED && $participant->status === 'cancelled') {
            $statusNotice = 'Penahanan slot berakhir karena batas waktu pemeriksaan bukti (24 jam) telah lewat.';
            if ($eventFull) {
                $statusNotice .= ' Slot sudah terpenuhi.';
            } elseif ($canRejoin) {
                $statusNotice .= ' Slot masih tersedia, Anda dapat mendaftar kembali.';
            }
        } elseif ($payment->status === Payment::STATUS_PROOF_UPLOADED && $participant->status === 'waiting_payment') {
            $statusNotice = 'Bukti sudah diterima dan sedang menunggu pemeriksaan penerima. Anda tidak perlu mengunggah ulang selama pemeriksaan berlangsung.';
        } elseif ($payment->status === Payment::STATUS_REJECTED && $participant->status === 'cancelled') {
            $statusNotice = 'Bukti pembayaran ditolak dan slot pendaftaran telah dilepas.';
            if ($eventFull) {
                $statusNotice .= ' Slot sudah terpenuhi.';
            } elseif ($canRejoin) {
                $statusNotice .= ' Slot masih tersedia, Anda dapat mendaftar kembali.';
            }
        }

        $qrisUrl = null;
        if ($payment->destination_qris) {
            $qrisUrl = Str::startsWith($payment->destination_qris, ['http://', 'https://'])
                ? $payment->destination_qris
                : url('/media/' . ltrim($payment->destination_qris, '/'));
        }

        return view('user.payment.show', compact(
            'event',
            'participant',
            'payment',
            'maxAttempts',
            'canUpload',
            'qrisUrl',
            'reviewDeadlineAt',
            'reviewSlaExpired',
            'eventFull',
            'canRejoin',
            'statusNotice'
        ));
    }

    public function store(Request $request, Participant $participant, PaymentService $payments)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'user', 403);
        abort_unless((int) $participant->user_id === (int) $user->getKey(), 404);

        $event = $participant->participatable;
        abort_unless($event instanceof Event && (float) $event->registration_fee > 0, 404);

        if ($participant->status === 'cancelled') {
            return redirect()
                ->route('user.payments.show', $participant)
                ->withErrors(['payment' => 'Waktu pembayaran habis, slot sudah dilepas.']);
        }

        abort_unless($participant->status === 'waiting_payment', 403);

        $validated = $request->validate([
            'proof' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'sender_name' => ['required', 'string', 'max:255'],
            'transferred_at' => ['required', 'date'],
        ], [
            'proof.required' => 'Bukti transfer wajib diunggah.',
            'proof.image' => 'Bukti transfer harus berupa gambar.',
            'proof.mimes' => 'Bukti transfer harus berformat JPG, JPEG, PNG, atau WEBP.',
            'proof.max' => 'Ukuran bukti transfer maksimal 2 MB.',
            'sender_name.required' => 'Nama pengirim wajib diisi.',
            'sender_name.max' => 'Nama pengirim maksimal 255 karakter.',
            'transferred_at.required' => 'Waktu transfer wajib diisi.',
            'transferred_at.date' => 'Waktu transfer tidak valid.',
        ]);

        $payment = $payments->forParticipant($participant);
        if (!$payment) {
            throw ValidationException::withMessages([
                'payment' => 'Pembayaran tidak tersedia. Pendaftaran mungkin sudah berubah atau event ini gratis.',
            ]);
        }

        $payment = $payments->expireIfDue($payment);

        try {
            $payments->submitProof(
                $payment,
                $request->file('proof'),
                [
                    'sender_name' => $validated['sender_name'],
                    'transferred_at' => $validated['transferred_at'],
                ],
                $user
            );
        } catch (AuthorizationException $exception) {
            abort(403, 'Anda tidak berhak mengunggah bukti pembayaran ini.');
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput();
        }

        return redirect()
            ->route('user.payments.show', $participant)
            ->with('success', 'Bukti transfer berhasil dikirim dan sedang menunggu pemeriksaan penerima.');
    }
}
