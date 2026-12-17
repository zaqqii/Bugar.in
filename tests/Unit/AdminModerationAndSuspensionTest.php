<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use App\Models\Community;
use App\Models\Report;
use App\Models\User;
use App\Services\SuspensionService;
use DomainException;
use InvalidArgumentException;
use Tests\TestCase;

class AdminModerationAndSuspensionTest extends TestCase
{
    public function test_report_status_labels_badge_classes_and_static_formatter(): void
    {
        $expectedLabels = [
            'pending' => 'Belum dicek',
            'under_review' => 'Sedang ditinjau',
            'resolved' => 'Selesai',
            'dismissed' => 'Ditolak',
        ];

        foreach ($expectedLabels as $status => $label) {
            $report = new Report(['status' => $status]);
            $this->assertSame($label, $report->status_label);
            $this->assertSame($label, Report::formatStatus($status));
            $this->assertSame(Report::STATUS_BADGE_CLASSES[$status], $report->status_badge_class);
        }

        $this->assertSame('-', Report::formatStatus(null));
        $this->assertSame('custom status', Report::formatStatus('custom_status'));
    }

    public function test_community_suspension_helper(): void
    {
        $activeCommunity = new Community(['is_active' => true]);
        $suspendedCommunity = new Community(['is_active' => false]);

        $this->assertFalse($activeCommunity->isSuspended());
        $this->assertTrue($suspendedCommunity->isSuspended());
    }

    public function test_suspension_service_rejects_short_reason_for_user_and_community(): void
    {
        $service = new SuspensionService();
        $user = new User(['role' => 'user', 'is_active' => true]);
        $community = new Community(['is_active' => true]);

        try {
            $service->suspendUser($user, '  pendek  ');
            $this->fail('Seharusnya melempar InvalidArgumentException saat alasan kurang dari 10 karakter.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('10 karakter', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $service->suspendCommunity($community, 'terlalu');
    }

    public function test_suspension_service_blocks_self_suspension_and_admin_suspension(): void
    {
        $service = new SuspensionService();

        $actor = new User(['role' => 'admin', 'is_active' => true]);
        $actor->id = 1;

        try {
            $service->suspendUser($actor, 'Alasan valid lebih dari sepuluh karakter', $actor);
            $this->fail('Seharusnya melempar DomainException saat menangguhkan diri sendiri.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('diri', strtolower($e->getMessage()));
        }

        $otherAdmin = new User(['role' => 'admin', 'is_active' => true]);
        $otherAdmin->id = 2;

        $this->expectException(DomainException::class);
        $service->suspendUser($otherAdmin, 'Alasan valid lebih dari sepuluh karakter', $actor);
    }

    public function test_audit_log_model_casts_and_relationships(): void
    {
        $log = new AuditLog([
            'action' => 'user.suspended',
            'old_values' => ['is_active' => true],
            'new_values' => ['is_active' => false],
        ]);

        $this->assertSame(['is_active' => true], $log->old_values);
        $this->assertSame(['is_active' => false], $log->new_values);
        $this->assertTrue(method_exists($log, 'user'));
        $this->assertTrue(method_exists($log, 'auditable'));
    }
}
