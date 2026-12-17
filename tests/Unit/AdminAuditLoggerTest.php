<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Tests\TestCase;

class AdminAuditLoggerTest extends TestCase
{
    public function test_audit_logger_record_fails_safely_without_breaking_business_flow(): void
    {
        $subject = new User(['name' => 'Target User', 'role' => 'user']);
        $subject->id = 123;

        // Di unit test tanpa RefreshDatabase / tabel audit_logs, AuditLogger tidak boleh melempar exception.
        $result = AuditLogger::record(
            'user.suspended',
            $subject,
            ['is_active' => true],
            ['is_active' => false]
        );

        $this->assertNull($result);
    }

    public function test_audit_log_model_fillable_fields_and_array_casts(): void
    {
        $log = new AuditLog([
            'user_id' => 1,
            'action' => 'report.resolved',
            'auditable_type' => User::class,
            'auditable_id' => 77,
            'old_values' => ['status' => 'under_review'],
            'new_values' => ['status' => 'resolved'],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);

        $this->assertSame(1, $log->user_id);
        $this->assertSame('report.resolved', $log->action);
        $this->assertSame(User::class, $log->auditable_type);
        $this->assertSame(77, $log->auditable_id);
        $this->assertSame(['status' => 'under_review'], $log->old_values);
        $this->assertSame(['status' => 'resolved'], $log->new_values);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertSame('PHPUnit', $log->user_agent);
    }
}
