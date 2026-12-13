<?php

namespace App\Http\Controllers\PenyediaKomunitas;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PembayaranController extends Controller
{
    private const FILTERS = ['all', 'awaiting_proof', 'proof_uploaded', 'rejected'];

    public function index(Request $request, PaymentService $payments)
    {
        $user = $request->user();
        $status = $request->query('status', Payment::STATUS_PROOF_UPLOADED);
        if (!in_array($status, self::FILTERS, true)) {
            $status = Payment::STATUS_PROOF_UPLOADED;
        }

        $query = Payment::query()
            ->where('purpose', Payment::PURPOSE_EVENT_REGISTRATION)
            ->whereIn('community_id', Community::query()->select('id')->where('owner_id', $user->getKey()))
            ->where(function ($outerQuery) {
                $outerQuery->whereHas('participant', function ($participantQuery) {
                    $participantQuery
                        ->where('status', 'waiting_payment')
                        ->where('participatable_type', Event::class);
                })->orWhere(function ($lateReviewQuery) {
                    $lateReviewQuery
                        ->where('status', Payment::STATUS_PROOF_UPLOADED)
                        ->whereHas('participant', function ($participantQuery) {
                            $participantQuery
                                ->where('status', 'cancelled')
                                ->where('participatable_type', Event::class);
                        });
                });
            })
            ->with([
                'community:id,name',
                'participant.user:id,name,avatar',
                'participant.participatable',
            ])
            ->latest('id');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $paymentsPage = $query->paginate(20)->withQueryString();
        $visiblePayments = $paymentsPage->getCollection();

        foreach ($visiblePayments as $key => $payment) {
            $updatedPayment = $payments->expireIfDue($payment);
            if ($updatedPayment->status === Payment::STATUS_EXPIRED) {
                $visiblePayments->forget($key);
            }
        }

        $paymentsPage->setCollection($visiblePayments->values());

        return view('penyedia-komunitas.pembayaran', [
            'payments' => $paymentsPage,
            'selectedStatus' => $status,
        ]);
    }

    public function approve(Request $request, Payment $payment, PaymentService $payments)
    {
        $event = $this->authorizeOwnedEventPayment($payment, $request->user());

        try {
            $payments->approve($payment, $request->user());
        } catch (AuthorizationException $exception) {
            abort(403, 'Anda tidak berhak memeriksa pembayaran komunitas ini.');
        } catch (ValidationException $exception) {
            return $this->reviewRedirect($request, $event)->withErrors($exception->errors());
        }

        return $this->reviewRedirect($request, $event)
            ->with('success', 'Pembayaran disetujui. Pendaftaran peserta telah dikonfirmasi.');
    }

    public function reject(Request $request, Payment $payment, PaymentService $payments)
    {
        $event = $this->authorizeOwnedEventPayment($payment, $request->user());

        try {
            $validated = $request->validate([
                'reason' => ['required', 'string', 'min:10', 'max:1000'],
            ], [
                'reason.required' => 'Alasan penolakan wajib diisi.',
                'reason.min' => 'Alasan penolakan minimal 10 karakter.',
                'reason.max' => 'Alasan penolakan maksimal 1.000 karakter.',
            ]);
        } catch (ValidationException $exception) {
            return $this->reviewRedirect($request, $event)
                ->withErrors($exception->errors())
                ->withInput($request->only('reason'));
        }

        try {
            $payments->reject($payment, $request->user(), $validated['reason']);
        } catch (AuthorizationException $exception) {
            abort(403, 'Anda tidak berhak memeriksa pembayaran komunitas ini.');
        } catch (ValidationException $exception) {
            return $this->reviewRedirect($request, $event)
                ->withErrors($exception->errors())
                ->withInput($request->only('reason'));
        }

        return $this->reviewRedirect($request, $event)
            ->with('success', 'Bukti transfer ditolak. Alasan penolakan disimpan dan dapat dilihat peserta.');
    }

    private function authorizeOwnedEventPayment(Payment $payment, User $user): Event
    {
        abort_unless(
            $payment->purpose === Payment::PURPOSE_EVENT_REGISTRATION
                && $payment->participant_id
                && Community::query()
                    ->whereKey($payment->community_id)
                    ->where('owner_id', $user->getKey())
                    ->exists(),
            404
        );

        $participant = Participant::query()
            ->with('participatable')
            ->find($payment->participant_id);

        abort_unless(
            $participant
                && $participant->participatable instanceof Event
                && (int) $participant->participatable->community_id === (int) $payment->community_id,
            404
        );

        return $participant->participatable;
    }

    private function reviewRedirect(Request $request, Event $event)
    {
        $requestedEventId = $request->input('return_event_id');
        $isValidEventId = is_string($requestedEventId)
            && ctype_digit($requestedEventId)
            && (int) $requestedEventId === (int) $event->getKey();

        if ($isValidEventId) {
            return redirect()->route('penyedia-komunitas.events.show', $event);
        }

        return redirect()->route('penyedia-komunitas.pembayaran.index', ['status' => 'all']);
    }
}
