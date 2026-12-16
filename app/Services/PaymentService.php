<?php

namespace App\Services;

use App\Models\Community;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Participant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function forParticipant(Participant $participant): ?Payment
    {
        $snapshot = Participant::query()->find($participant->getKey());
        if (!$snapshot || $snapshot->participatable_type !== Event::class) {
            return null;
        }

        return DB::transaction(function () use ($snapshot): ?Payment {
            User::query()
                ->whereKey($snapshot->user_id)
                ->lockForUpdate()
                ->first();

            $event = Event::withTrashed()
                ->whereKey($snapshot->participatable_id)
                ->lockForUpdate()
                ->first();

            $lockedParticipant = Participant::query()
                ->whereKey($snapshot->getKey())
                ->lockForUpdate()
                ->first();

            if (
                !$event
                || !$lockedParticipant
                || $lockedParticipant->participatable_type !== Event::class
                || (int) $lockedParticipant->participatable_id !== (int) $event->getKey()
                || $lockedParticipant->status !== 'waiting_payment'
            ) {
                return null;
            }

            if ((float) $event->registration_fee <= 0) {
                return null;
            }

            $approved = Payment::query()
                ->where('participant_id', $lockedParticipant->getKey())
                ->where('purpose', Payment::PURPOSE_EVENT_REGISTRATION)
                ->where('status', Payment::STATUS_APPROVED)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            if ($approved) {
                return $approved;
            }

            $existing = Payment::query()
                ->where('participant_id', $lockedParticipant->getKey())
                ->where('purpose', Payment::PURPOSE_EVENT_REGISTRATION)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($existing && $this->belongsToCurrentRegistration($existing, $lockedParticipant)) {
                if ($existing->status === Payment::STATUS_EXPIRED) {
                    $this->cancelWaitingParticipant($lockedParticipant, $event);
                    return $existing;
                }

                if (
                    $existing->status === Payment::STATUS_REJECTED
                    && (int) $existing->proof_attempts >= (int) config('payment.max_proof_attempts', 3)
                    && !$this->isPastDeadline($existing)
                ) {
                    // A new payment gets its own bounded proof attempts while the same registration is still open.
                } else {
                    $this->expireLockedIfDue($existing, $lockedParticipant, $event);

                    return $existing;
                }
            }

            $destination = $this->eventDestination($event);
            if (!$lockedParticipant->registered_at) {
                throw ValidationException::withMessages([
                    'payment' => 'Waktu pendaftaran event tidak tersedia untuk menentukan batas pembayaran.',
                ]);
            }
            $registeredAt = Carbon::parse($lockedParticipant->registered_at);

            $payment = new Payment();
            $payment->purpose = Payment::PURPOSE_EVENT_REGISTRATION;
            $payment->method = $destination['method'];
            $payment->status = Payment::STATUS_AWAITING_PROOF;
            $payment->payer_id = $lockedParticipant->user_id;
            $payment->participant_id = $lockedParticipant->getKey();
            $payment->community_id = $event->community_id;
            $payment->amount = $event->registration_fee;
            $payment->destination_bank = $destination['bank'];
            $payment->destination_account = $destination['account'];
            $payment->destination_name = $destination['name'];
            $payment->destination_qris = $destination['qris'];
            $payment->proof_attempts = 0;
            $payment->expires_at = $registeredAt->copy()->addHours((int) config('payment.payment_window_hours', 24));
            $payment->save();

            $this->expireLockedIfDue($payment, $lockedParticipant, $event);

            return $payment;
        });
    }

    public function createCommunityVerification(Community $community, string $accountKey, User $payer): Payment
    {
        return DB::transaction(function () use ($community, $accountKey, $payer): Payment {
            $lockedCommunity = Community::withTrashed()
                ->whereKey($community->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedCommunity->owner_id !== (int) $payer->getKey()) {
                throw new AuthorizationException('Hanya pemilik komunitas yang dapat membuat pembayaran verifikasi.');
            }

            $latest = Payment::query()
                ->where('community_id', $lockedCommunity->getKey())
                ->where('purpose', Payment::PURPOSE_COMMUNITY_VERIFICATION)
                ->orderByDesc('id')
                ->first();

            if ($lockedCommunity->verification_status === 'verified') {
                if ($latest?->status === Payment::STATUS_APPROVED) {
                    return $latest;
                }

                throw ValidationException::withMessages([
                    'payment' => 'Komunitas ini sudah terverifikasi.',
                ]);
            }

            if ($lockedCommunity->verification_type !== 'paid') {
                throw ValidationException::withMessages([
                    'payment' => 'Komunitas belum memiliki pengajuan verifikasi berbayar.',
                ]);
            }

            if ($latest && $this->isActiveVerificationPayment($latest)) {
                return $latest;
            }

            $accounts = config('payment.admin_accounts', []);
            $account = $accounts[$accountKey] ?? null;
            if (!is_array($account) || ($account['key'] ?? null) !== $accountKey) {
                throw ValidationException::withMessages([
                    'accountKey' => 'Rekening tujuan pembayaran admin tidak tersedia.',
                ]);
            }

            if (
                !filled($account['account'] ?? null)
                || !filled($account['name'] ?? null)
                || str_starts_with((string) $account['account'], 'ISI_')
                || str_starts_with((string) $account['name'], 'ISI_')
                || ($accountKey === 'qris' && !filled($account['qris_image'] ?? null))
            ) {
                throw ValidationException::withMessages([
                    'accountKey' => 'Data rekening admin belum diatur. Silakan hubungi admin sebelum membuat pembayaran.',
                ]);
            }

            if ((float) $lockedCommunity->verification_fee <= 0) {
                throw ValidationException::withMessages([
                    'payment' => 'Nominal verifikasi komunitas belum tersedia.',
                ]);
            }

            $qris = filled($account['qris_image'] ?? null) ? $account['qris_image'] : null;
            $payment = new Payment();
            $payment->purpose = Payment::PURPOSE_COMMUNITY_VERIFICATION;
            $payment->method = $qris ? Payment::METHOD_QRIS : Payment::METHOD_VIRTUAL_ACCOUNT;
            $payment->status = Payment::STATUS_AWAITING_PROOF;
            $payment->payer_id = $payer->getKey();
            $payment->participant_id = null;
            $payment->community_id = $lockedCommunity->getKey();
            $payment->amount = $lockedCommunity->verification_fee;
            $payment->destination_bank = $account['bank'] ?? null;
            $payment->destination_account = $account['account'] ?? null;
            $payment->destination_name = $account['name'] ?? null;
            $payment->destination_qris = $qris;
            $payment->proof_attempts = 0;
            $payment->expires_at = null;
            $payment->save();

            return $payment;
        });
    }

    public function submitProof(Payment $payment, UploadedFile $file, array $meta, User $payer): Payment
    {
        Validator::make(
            ['proof' => $file],
            ['proof' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048']],
            [
                'proof.required' => 'Bukti transfer wajib diunggah.',
                'proof.image' => 'Bukti transfer harus berupa gambar.',
                'proof.mimes' => 'Bukti transfer harus berformat JPG, JPEG, PNG, atau WEBP.',
                'proof.max' => 'Ukuran bukti transfer maksimal 2 MB.',
            ]
        )->validate();

        $details = Validator::make($meta, [
            'sender_name' => ['required', 'string', 'max:255'],
            'transferred_at' => ['required', 'date'],
        ], [
            'sender_name.required' => 'Nama pengirim wajib diisi.',
            'sender_name.max' => 'Nama pengirim maksimal 255 karakter.',
            'transferred_at.required' => 'Waktu transfer wajib diisi.',
            'transferred_at.date' => 'Waktu transfer tidak valid.',
        ])->validate();

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        if (!in_array($extension, ['jpeg', 'jpg', 'png', 'webp'], true)) {
            throw ValidationException::withMessages([
                'proof' => 'Format bukti transfer tidak didukung.',
            ]);
        }

        $snapshot = Payment::query()->findOrFail($payment->getKey());
        $expired = false;
        $oldProofPath = null;

        $updatedPayment = DB::transaction(function () use (
            $snapshot,
            $file,
            $details,
            $payer,
            $extension,
            &$expired,
            &$oldProofPath
        ): Payment {
            if ($snapshot->purpose === Payment::PURPOSE_EVENT_REGISTRATION) {
                [$lockedPayment, $participant, $event] = $this->lockEventPaymentContext($snapshot);

                if ((int) $lockedPayment->payer_id !== (int) $payer->getKey()) {
                    throw new AuthorizationException('Anda tidak berhak mengunggah bukti pembayaran ini.');
                }

                if ($participant->status !== 'waiting_payment') {
                    throw ValidationException::withMessages([
                        'payment' => 'Pendaftaran ini sudah tidak menunggu pembayaran.',
                    ]);
                }

                $this->assertProofCanBeSubmitted($lockedPayment);
                if ($this->isPastDeadline($lockedPayment)) {
                    $this->expireLockedIfDue($lockedPayment, $participant, $event);
                    $expired = true;
                    return $lockedPayment;
                }
            } else {
                $lockedPayment = Payment::query()
                    ->whereKey($snapshot->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedPayment->payer_id !== (int) $payer->getKey()) {
                    throw new AuthorizationException('Anda tidak berhak mengunggah bukti pembayaran ini.');
                }

                $community = Community::withTrashed()
                    ->whereKey($lockedPayment->community_id)
                    ->lockForUpdate()
                    ->first();

                if (!$community || (int) $community->owner_id !== (int) $payer->getKey()) {
                    throw new AuthorizationException('Anda tidak berhak mengunggah bukti pembayaran ini.');
                }

                $this->assertProofCanBeSubmitted($lockedPayment);
            }

            if ((int) $lockedPayment->proof_attempts >= (int) config('payment.max_proof_attempts', 3)) {
                throw ValidationException::withMessages([
                    'proof' => 'Batas unggah bukti transfer untuk pembayaran ini sudah tercapai.',
                ]);
            }

            $oldProofPath = $lockedPayment->proof_path;
            $newProofPath = $file->storeAs(
                'payments/' . $lockedPayment->getKey(),
                Str::uuid() . '.' . $extension,
                'r2_private'
            );

            if (!is_string($newProofPath) || $newProofPath === '') {
                throw ValidationException::withMessages([
                    'proof' => 'Bukti transfer gagal disimpan. Silakan coba lagi.',
                ]);
            }

            $lockedPayment->proof_path = $newProofPath;
            $lockedPayment->proof_uploaded_at = now();
            $lockedPayment->proof_attempts = (int) $lockedPayment->proof_attempts + 1;
            $lockedPayment->sender_name = trim($details['sender_name']);
            $lockedPayment->transferred_at = Carbon::parse($details['transferred_at']);
            $lockedPayment->status = Payment::STATUS_PROOF_UPLOADED;
            $lockedPayment->reviewed_by = null;
            $lockedPayment->reviewed_at = null;
            $lockedPayment->rejection_reason = null;
            $lockedPayment->save();

            return $lockedPayment;
        });

        if ($expired) {
            throw ValidationException::withMessages([
                'payment' => 'Waktu pembayaran habis, slot sudah dilepas.',
            ]);
        }

        if (
            filled($oldProofPath)
            && $oldProofPath !== $updatedPayment->proof_path
            && Str::startsWith($oldProofPath, 'payments/' . $updatedPayment->getKey() . '/')
        ) {
            Storage::disk('r2_private')->delete($oldProofPath);
        }

        return $updatedPayment;
    }

    public function approve(Payment $payment, User $reviewer): Payment
    {
        $snapshot = Payment::query()->findOrFail($payment->getKey());

        if ($snapshot->purpose === Payment::PURPOSE_EVENT_REGISTRATION) {
            return DB::transaction(function () use ($snapshot, $reviewer): Payment {
                [$lockedPayment, $participant, $event] = $this->lockEventPaymentContext($snapshot);
                $this->authorizeReviewer($lockedPayment, $reviewer, $event);

                if ($lockedPayment->status === Payment::STATUS_APPROVED) {
                    return $lockedPayment;
                }

                if ($lockedPayment->status !== Payment::STATUS_PROOF_UPLOADED) {
                    throw ValidationException::withMessages([
                        'payment' => 'Pembayaran ini belum memiliki bukti yang menunggu pemeriksaan.',
                    ]);
                }

                if (!in_array($participant->status, ['waiting_payment', 'cancelled'], true)) {
                    throw ValidationException::withMessages([
                        'payment' => 'Pendaftaran ini sudah tidak menunggu pembayaran.',
                    ]);
                }

                if ($participant->status === 'waiting_payment' && $lockedPayment->isReviewSlaExpired()) {
                    $this->cancelWaitingParticipant($participant, $event);
                }

                if ($participant->status === 'cancelled') {
                    if ($event->isFull()) {
                        throw ValidationException::withMessages([
                            'payment' => 'Kuota penuh.',
                        ]);
                    }
                } elseif ($event->capacity !== null && $event->seatsTaken() > $event->capacity) {
                    throw ValidationException::withMessages([
                        'payment' => 'Kuota penuh.',
                    ]);
                }

                $participant->status = 'registered';
                $participant->cancelled_at = null;
                $participant->save();
                $event->syncParticipantsCount();

                $oldStatus = $lockedPayment->status;
                $lockedPayment->status = Payment::STATUS_APPROVED;
                $lockedPayment->reviewed_by = $reviewer->getKey();
                $lockedPayment->reviewed_at = now();
                $lockedPayment->rejection_reason = null;
                $lockedPayment->save();

                AuditLogger::record('payment.approved', $lockedPayment, ['status' => $oldStatus], ['status' => $lockedPayment->status]);

                return $lockedPayment;
            });
        }

        return DB::transaction(function () use ($snapshot, $reviewer): Payment {
            $lockedPayment = Payment::query()
                ->whereKey($snapshot->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $this->authorizeReviewer($lockedPayment, $reviewer);

            if ($lockedPayment->status === Payment::STATUS_APPROVED) {
                return $lockedPayment;
            }

            if ($lockedPayment->status !== Payment::STATUS_PROOF_UPLOADED) {
                throw ValidationException::withMessages([
                    'payment' => 'Pembayaran ini belum memiliki bukti yang menunggu pemeriksaan.',
                ]);
            }

            $community = Community::withTrashed()
                ->whereKey($lockedPayment->community_id)
                ->lockForUpdate()
                ->firstOrFail();
            $oldStatus = $community->verification_status;

            $community->verification_status = 'verified';
            $community->verified_at = now();
            $community->rejection_reason = null;
            $community->save();

            $oldPaymentStatus = $lockedPayment->status;
            $lockedPayment->status = Payment::STATUS_APPROVED;
            $lockedPayment->reviewed_by = $reviewer->getKey();
            $lockedPayment->reviewed_at = now();
            $lockedPayment->rejection_reason = null;
            $lockedPayment->save();

            AuditLogger::record('community.verified', $community, ['status' => $oldStatus], ['status' => 'verified']);
            AuditLogger::record('payment.approved', $lockedPayment, ['status' => $oldPaymentStatus], ['status' => $lockedPayment->status]);

            return $lockedPayment;
        });
    }

    public function reject(Payment $payment, User $reviewer, string $reason): Payment
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penolakan wajib berisi minimal 10 karakter.',
            ]);
        }

        $snapshot = Payment::query()->findOrFail($payment->getKey());

        if ($snapshot->purpose === Payment::PURPOSE_EVENT_REGISTRATION) {
            return DB::transaction(function () use ($snapshot, $reviewer, $reason): Payment {
                [$lockedPayment, $participant, $event] = $this->lockEventPaymentContext($snapshot);
                $this->authorizeReviewer($lockedPayment, $reviewer, $event);

                if ($lockedPayment->status === Payment::STATUS_REJECTED) {
                    return $lockedPayment;
                }

                if ($lockedPayment->status !== Payment::STATUS_PROOF_UPLOADED) {
                    throw ValidationException::withMessages([
                        'payment' => 'Pembayaran ini belum memiliki bukti yang menunggu pemeriksaan.',
                    ]);
                }

                if (!in_array($participant->status, ['waiting_payment', 'cancelled'], true)) {
                    throw ValidationException::withMessages([
                        'payment' => 'Pendaftaran ini sudah tidak menunggu pembayaran.',
                    ]);
                }

                $oldStatus = $lockedPayment->status;
                $lockedPayment->status = Payment::STATUS_REJECTED;
                $lockedPayment->reviewed_by = $reviewer->getKey();
                $lockedPayment->reviewed_at = now();
                $lockedPayment->rejection_reason = $reason;
                $lockedPayment->save();

                $this->cancelWaitingParticipant($participant, $event);

                AuditLogger::record('payment.rejected', $lockedPayment, ['status' => $oldStatus], [
                    'status' => $lockedPayment->status,
                    'reason' => $reason,
                ]);

                return $lockedPayment;
            });
        }

        return DB::transaction(function () use ($snapshot, $reviewer, $reason): Payment {
            $lockedPayment = Payment::query()
                ->whereKey($snapshot->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $this->authorizeReviewer($lockedPayment, $reviewer);

            if ($lockedPayment->status === Payment::STATUS_REJECTED) {
                return $lockedPayment;
            }

            if ($lockedPayment->status !== Payment::STATUS_PROOF_UPLOADED) {
                throw ValidationException::withMessages([
                    'payment' => 'Pembayaran ini belum memiliki bukti yang menunggu pemeriksaan.',
                ]);
            }

            $community = Community::withTrashed()
                ->whereKey($lockedPayment->community_id)
                ->lockForUpdate()
                ->firstOrFail();
            $oldStatus = $community->verification_status;
            $oldPaymentStatus = $lockedPayment->status;

            $community->verification_status = 'rejected';
            $community->rejection_reason = $reason;
            $community->save();

            $lockedPayment->status = Payment::STATUS_REJECTED;
            $lockedPayment->reviewed_by = $reviewer->getKey();
            $lockedPayment->reviewed_at = now();
            $lockedPayment->rejection_reason = $reason;
            $lockedPayment->save();

            AuditLogger::record('community.rejected', $community, ['status' => $oldStatus], [
                'status' => 'rejected',
                'reason' => $reason,
            ]);
            AuditLogger::record('payment.rejected', $lockedPayment, ['status' => $oldPaymentStatus], [
                'status' => $lockedPayment->status,
                'reason' => $reason,
            ]);

            return $lockedPayment;
        });
    }

    public function expireIfDue(Payment $payment): Payment
    {
        $snapshot = Payment::query()->findOrFail($payment->getKey());
        if ($snapshot->purpose !== Payment::PURPOSE_EVENT_REGISTRATION) {
            return $snapshot;
        }

        return DB::transaction(function () use ($snapshot): Payment {
            [$lockedPayment, $participant, $event] = $this->lockEventPaymentContext($snapshot);
            $this->expireLockedIfDue($lockedPayment, $participant, $event);

            return $lockedPayment;
        });
    }

    /**
     * Evaluasi dan lepaskan slot seluruh pembayaran event yang melewati tenggat awal atau SLA 24 jam.
     * Harus dipanggil di dalam transaksi dengan baris event yang sudah terkunci.
     */
    public function expireOverdueForEvent(Event $lockedEvent): void
    {
        $participants = Participant::query()
            ->where('participatable_type', Event::class)
            ->where('participatable_id', $lockedEvent->getKey())
            ->where('status', 'waiting_payment')
            ->lockForUpdate()
            ->get();

        foreach ($participants as $participant) {
            $payment = Payment::query()
                ->where('participant_id', $participant->getKey())
                ->where('purpose', Payment::PURPOSE_EVENT_REGISTRATION)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($payment) {
                $this->expireLockedIfDue($payment, $participant, $lockedEvent);
            }
        }
    }

    public function canViewProof(Payment $payment, User $viewer): bool
    {
        if ((int) $payment->payer_id === (int) $viewer->getKey() || $viewer->isAdmin()) {
            return true;
        }

        if ($payment->purpose !== Payment::PURPOSE_EVENT_REGISTRATION || !$payment->participant_id) {
            return false;
        }

        $participant = Participant::query()->find($payment->participant_id);
        if (!$participant || $participant->participatable_type !== Event::class) {
            return false;
        }

        $event = Event::withTrashed()->find($participant->participatable_id);
        if (!$event || (int) $event->community_id !== (int) $payment->community_id) {
            return false;
        }

        return Community::withTrashed()
            ->whereKey($event->community_id)
            ->where('owner_id', $viewer->getKey())
            ->exists();
    }

    private function isActiveVerificationPayment(Payment $payment): bool
    {
        return in_array($payment->status, [
            Payment::STATUS_AWAITING_PROOF,
            Payment::STATUS_PROOF_UPLOADED,
        ], true) || (
            $payment->status === Payment::STATUS_REJECTED
            && (int) $payment->proof_attempts < (int) config('payment.max_proof_attempts', 3)
        );
    }

    private function assertProofCanBeSubmitted(Payment $payment): void
    {
        if (!in_array($payment->status, [Payment::STATUS_AWAITING_PROOF, Payment::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages([
                'payment' => 'Bukti hanya dapat diunggah untuk pembayaran yang menunggu bukti atau ditolak.',
            ]);
        }

        if ((int) $payment->proof_attempts >= (int) config('payment.max_proof_attempts', 3)) {
            throw ValidationException::withMessages([
                'proof' => 'Batas unggah bukti transfer untuk pembayaran ini sudah tercapai.',
            ]);
        }
    }

    private function isPastDeadline(Payment $payment): bool
    {
        return $payment->expires_at !== null && now()->greaterThanOrEqualTo($payment->expires_at);
    }

    private function expireLockedIfDue(Payment $payment, Participant $participant, Event $event): void
    {
        if ($payment->status === Payment::STATUS_EXPIRED) {
            $this->cancelWaitingParticipant($participant, $event);
            return;
        }

        if ($payment->purpose !== Payment::PURPOSE_EVENT_REGISTRATION) {
            return;
        }

        if (
            in_array($payment->status, [Payment::STATUS_AWAITING_PROOF, Payment::STATUS_REJECTED], true)
            && $this->isPastDeadline($payment)
        ) {
            $payment->status = Payment::STATUS_EXPIRED;
            $payment->save();

            if ($this->belongsToCurrentRegistration($payment, $participant)) {
                $this->cancelWaitingParticipant($participant, $event);
            }

            return;
        }

        if (
            $payment->status === Payment::STATUS_PROOF_UPLOADED
            && $payment->isReviewSlaExpired()
            && $this->belongsToCurrentRegistration($payment, $participant)
        ) {
            $this->cancelWaitingParticipant($participant, $event);
        }
    }

    private function belongsToCurrentRegistration(Payment $payment, Participant $participant): bool
    {
        if (!$payment->expires_at || !$participant->registered_at) {
            return false;
        }

        $paymentRegistrationTime = Carbon::parse($payment->expires_at)
            ->subHours((int) config('payment.payment_window_hours', 24));

        return $paymentRegistrationTime->equalTo(Carbon::parse($participant->registered_at));
    }

    private function cancelWaitingParticipant(Participant $participant, Event $event): void
    {
        if ($participant->status !== 'waiting_payment') {
            return;
        }

        $participant->status = 'cancelled';
        $participant->cancelled_at = now();
        $participant->save();

        $event->syncParticipantsCount();
    }

    /** @return array{0: Payment, 1: Participant, 2: Event} */
    private function lockEventPaymentContext(Payment $snapshot): array
    {
        if (!$snapshot->participant_id) {
            throw ValidationException::withMessages([
                'payment' => 'Pembayaran ini tidak memiliki data pendaftaran event.',
            ]);
        }

        $participantSnapshot = Participant::query()->find($snapshot->participant_id);
        if (!$participantSnapshot || $participantSnapshot->participatable_type !== Event::class) {
            throw ValidationException::withMessages([
                'payment' => 'Pendaftaran event untuk pembayaran ini tidak ditemukan.',
            ]);
        }

        User::query()
            ->whereKey($participantSnapshot->user_id)
            ->lockForUpdate()
            ->first();

        $event = Event::withTrashed()
            ->whereKey($participantSnapshot->participatable_id)
            ->lockForUpdate()
            ->first();

        $participant = Participant::query()
            ->whereKey($snapshot->participant_id)
            ->lockForUpdate()
            ->first();

        $lockedPayment = Payment::query()
            ->whereKey($snapshot->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if (
            !$event
            || !$participant
            || $participant->participatable_type !== Event::class
            || (int) $participant->participatable_id !== (int) $event->getKey()
            || (int) $event->community_id !== (int) $lockedPayment->community_id
        ) {
            throw ValidationException::withMessages([
                'payment' => 'Data event atau komunitas tujuan pembayaran tidak valid.',
            ]);
        }

        return [$lockedPayment, $participant, $event];
    }

    private function authorizeReviewer(Payment $payment, User $reviewer, ?Event $event = null): void
    {
        if ($payment->purpose === Payment::PURPOSE_COMMUNITY_VERIFICATION) {
            if (!$reviewer->isAdmin()) {
                throw new AuthorizationException('Hanya admin yang dapat meninjau pembayaran verifikasi komunitas.');
            }

            return;
        }

        if (!$event) {
            throw new AuthorizationException('Event penerima pembayaran tidak valid.');
        }

        $isOwner = Community::withTrashed()
            ->whereKey($event->community_id)
            ->where('owner_id', $reviewer->getKey())
            ->exists();

        if (!$isOwner) {
            throw new AuthorizationException('Hanya pemilik komunitas penyelenggara yang dapat meninjau pembayaran ini.');
        }
    }

    private function eventDestination(Event $event): array
    {
        $community = Community::withTrashed()->find($event->community_id);
        if (!$community) {
            throw ValidationException::withMessages([
                'payment' => 'Komunitas penyelenggara tidak ditemukan.',
            ]);
        }

        $category = strtolower(trim((string) $event->payment_category));
        if ($category === 'qris') {
            $method = Payment::METHOD_QRIS;
            $qris = $event->qris_image ?: $community->payment_qris_image;
            if (!$qris) {
                throw ValidationException::withMessages([
                    'payment' => 'QRIS tujuan pembayaran event dan komunitas belum tersedia.',
                ]);
            }

            return ['method' => $method, 'bank' => null, 'account' => null, 'name' => null, 'qris' => $qris];
        }

        if (in_array($category, ['ewallet', 'cash'], true)) {
            throw ValidationException::withMessages([
                'payment' => 'Metode event ini belum didukung. PAY-02 hanya mendukung transfer bank manual atau QRIS.',
            ]);
        }

        if ($category !== '' && $category !== 'bank') {
            throw ValidationException::withMessages([
                'payment' => 'Kategori pembayaran event tidak dikenali.',
            ]);
        }

        $account = $event->payment_account ?: $community->payment_account;
        if (!$account) {
            throw ValidationException::withMessages([
                'payment' => 'Nomor rekening tujuan pembayaran event dan komunitas belum tersedia.',
            ]);
        }

        return [
            'method' => Payment::METHOD_VIRTUAL_ACCOUNT,
            'bank' => $event->payment_method ?: $community->payment_bank,
            'account' => $account,
            'name' => $event->payment_account_name ?: $community->payment_account_name,
            'qris' => null,
        ];
    }
}
