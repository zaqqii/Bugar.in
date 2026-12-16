<?php

namespace App\Services;

use App\Models\Community;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SuspensionService
{
    public const MIN_REASON_LENGTH = 10;

    /**
     * Tangguhkan akun pengguna, hapus seluruh sesi miliknya, dan catat audit log.
     *
     * @throws InvalidArgumentException Jika alasan kurang dari 10 karakter
     * @throws DomainException Jika mencoba menangguhkan diri sendiri atau akun admin
     */
    public function suspendUser(User $user, string $reason, ?User $actor = null): User
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < self::MIN_REASON_LENGTH) {
            throw new InvalidArgumentException('Alasan penangguhan wajib diisi minimal 10 karakter.');
        }

        if ($actor && $actor->id === $user->id) {
            throw new DomainException('Anda tidak dapat menangguhkan akun Anda sendiri.');
        }

        if ($user->isAdmin()) {
            throw new DomainException('Akun administrator tidak dapat ditangguhkan.');
        }

        return DB::transaction(function () use ($user, $cleanReason) {
            /** @var User $target */
            $target = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($target->isAdmin()) {
                throw new DomainException('Akun administrator tidak dapat ditangguhkan.');
            }

            $oldValues = [
                'is_active' => (bool) $target->is_active,
                'suspended_reason' => $target->suspended_reason,
                'suspended_at' => $target->suspended_at?->toIso8601String(),
            ];

            $target->is_active = false;
            $target->suspended_reason = $cleanReason;
            $target->suspended_at = now();
            $target->remember_token = null;
            $target->save();

            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $target->id)
                ->delete();

            AuditLogger::record('user.suspended', $target, $oldValues, [
                'is_active' => false,
                'suspended_reason' => $target->suspended_reason,
                'suspended_at' => $target->suspended_at?->toIso8601String(),
            ]);

            return $target;
        });
    }

    /**
     * Aktifkan kembali akun pengguna yang ditangguhkan dan catat audit log.
     */
    public function activateUser(User $user, ?User $actor = null): User
    {
        return DB::transaction(function () use ($user) {
            /** @var User $target */
            $target = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $oldValues = [
                'is_active' => (bool) $target->is_active,
                'suspended_reason' => $target->suspended_reason,
                'suspended_at' => $target->suspended_at?->toIso8601String(),
            ];

            $target->is_active = true;
            $target->suspended_reason = null;
            $target->suspended_at = null;
            $target->save();

            AuditLogger::record('user.activated', $target, $oldValues, [
                'is_active' => true,
                'suspended_reason' => null,
                'suspended_at' => null,
            ]);

            return $target;
        });
    }

    /**
     * Tangguhkan komunitas beserta alasan dan catat audit log.
     *
     * @throws InvalidArgumentException Jika alasan kurang dari 10 karakter
     */
    public function suspendCommunity(Community $community, string $reason, ?User $actor = null): Community
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < self::MIN_REASON_LENGTH) {
            throw new InvalidArgumentException('Alasan penangguhan wajib diisi minimal 10 karakter.');
        }

        return DB::transaction(function () use ($community, $cleanReason) {
            /** @var Community $target */
            $target = Community::whereKey($community->id)->lockForUpdate()->firstOrFail();

            $oldValues = [
                'is_active' => (bool) $target->is_active,
                'suspended_reason' => $target->suspended_reason,
                'suspended_at' => $target->suspended_at?->toIso8601String(),
            ];

            $target->is_active = false;
            $target->suspended_reason = $cleanReason;
            $target->suspended_at = now();
            $target->save();

            AuditLogger::record('community.suspended', $target, $oldValues, [
                'is_active' => false,
                'suspended_reason' => $target->suspended_reason,
                'suspended_at' => $target->suspended_at?->toIso8601String(),
            ]);

            return $target;
        });
    }

    /**
     * Aktifkan kembali komunitas yang ditangguhkan dan catat audit log.
     */
    public function activateCommunity(Community $community, ?User $actor = null): Community
    {
        return DB::transaction(function () use ($community) {
            /** @var Community $target */
            $target = Community::whereKey($community->id)->lockForUpdate()->firstOrFail();

            $oldValues = [
                'is_active' => (bool) $target->is_active,
                'suspended_reason' => $target->suspended_reason,
                'suspended_at' => $target->suspended_at?->toIso8601String(),
            ];

            $target->is_active = true;
            $target->suspended_reason = null;
            $target->suspended_at = null;
            $target->save();

            AuditLogger::record('community.activated', $target, $oldValues, [
                'is_active' => true,
                'suspended_reason' => null,
                'suspended_at' => null,
            ]);

            return $target;
        });
    }
}
