<?php

namespace Tests\Unit;

use App\Models\Attendance;
use App\Models\PointsHistory;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UserAttendanceAndPointsHistoryModelTest extends TestCase
{
    public function test_attendance_model_casts_timestamps_and_defines_relations(): void
    {
        $attendance = new Attendance([
            'participant_id' => 11,
            'marked_by' => 2,
            'check_in_at' => '2026-12-17 06:30:00',
            'check_out_at' => '2026-12-17 08:00:00',
            'method' => 'qr_scan',
            'notes' => 'Check-in tepat waktu',
        ]);

        $this->assertInstanceOf(Carbon::class, $attendance->check_in_at);
        $this->assertInstanceOf(Carbon::class, $attendance->check_out_at);
        $this->assertSame('qr_scan', $attendance->method);
        $this->assertTrue(method_exists($attendance, 'participant'));
        $this->assertTrue(method_exists($attendance, 'markedBy'));
    }

    public function test_points_history_model_table_fillable_and_relations(): void
    {
        $history = new PointsHistory([
            'user_id' => 7,
            'points' => 30,
            'source' => 'attendance',
            'description' => 'Check-in sesi lari pagi',
            'balance_after' => 230,
            'dedupe_key' => 'attendance:11',
        ]);

        $this->assertSame('points_histories', $history->getTable());
        $this->assertSame(30, $history->points);
        $this->assertSame('attendance', $history->source);
        $this->assertSame(230, $history->balance_after);
        $this->assertSame('attendance:11', $history->dedupe_key);
        $this->assertTrue(method_exists($history, 'user'));
        $this->assertTrue(method_exists($history, 'pointable'));
    }
}
