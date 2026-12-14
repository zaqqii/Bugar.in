<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    public const PURPOSE_EVENT_REGISTRATION = 'event_registration';
    public const PURPOSE_COMMUNITY_VERIFICATION = 'community_verification';

    public const METHOD_VIRTUAL_ACCOUNT = 'virtual_account';
    public const METHOD_QRIS = 'qris';

    public const STATUS_AWAITING_PROOF = 'awaiting_proof';
    public const STATUS_PROOF_UPLOADED = 'proof_uploaded';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'proof_uploaded_at' => 'datetime',
        'transferred_at' => 'datetime',
        'expires_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function payer()
    {
        return $this->belongsTo(User::class, 'payer_id');
    }

    public function participant()
    {
        return $this->belongsTo(Participant::class, 'participant_id');
    }

    public function community()
    {
        return $this->belongsTo(Community::class, 'community_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function reviewDeadlineAt(): ?\Carbon\Carbon
    {
        if (!$this->proof_uploaded_at) {
            return null;
        }

        return $this->proof_uploaded_at->copy()->addHours((int) config('payment.review_sla_hours', 24));
    }

    public function isReviewSlaExpired(): bool
    {
        $deadline = $this->reviewDeadlineAt();

        return $deadline !== null && now()->greaterThanOrEqualTo($deadline);
    }
}
