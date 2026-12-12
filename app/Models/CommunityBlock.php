<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CommunityBlock extends Model
{
    use HasFactory;

    protected $fillable = [
        'community_id',
        'user_id',
        'blocked_by',
        'reason',
    ];

    protected $casts = [
        'blocked_until' => 'datetime',
    ];

    public function community()
    {
        return $this->belongsTo(Community::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function blocker()
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /**
     * Hanya blokir yang masih aktif: permanen (blocked_until NULL) atau belum melewati blocked_until.
     */
    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('blocked_until')
              ->orWhere('blocked_until', '>', now());
        });
    }

    public function isPermanent(): bool
    {
        return $this->blocked_until === null;
    }

    public function isActive(): bool
    {
        return $this->isPermanent() || $this->blocked_until->isFuture();
    }

    public function blockedUntilFormatted(): ?string
    {
        if (! $this->blocked_until) {
            return null;
        }

        return $this->blocked_until
            ->timezone(config('app.timezone', 'Asia/Jakarta'))
            ->locale('id')
            ->translatedFormat('d F Y, H:i');
    }

    public function blockRejectionMessage(): string
    {
        if ($this->isPermanent()) {
            return 'Anda tidak dapat bergabung karena telah diblokir dari komunitas ini.';
        }

        return "Anda tidak dapat bergabung karena diblokir oleh komunitas ini hingga {$this->blockedUntilFormatted()} WIB.";
    }
}
