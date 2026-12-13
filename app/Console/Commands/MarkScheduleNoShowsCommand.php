<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

class MarkScheduleNoShowsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'schedules:mark-no-shows';

    /**
     * The console command description.
     */
    protected $description = 'Menandai peserta jadwal ber-streak yang tidak check-in melewati masa toleransi sebagai no_show.';

    /**
     * Execute the console command.
     */
    public function handle(AttendanceService $attendanceService): int
    {
        if (!config('schedules.no_show_enforcement', false)) {
            $this->info('Penandaan no_show otomatis nonaktif (SCHEDULE_NO_SHOW_ENFORCEMENT=false).');
            return self::SUCCESS;
        }

        $result = $attendanceService->markOverdueScheduleNoShows();

        $this->info("Selesai: {$result['participants_marked']} peserta ditandai no_show pada {$result['schedules_processed']} jadwal.");

        return self::SUCCESS;
    }
}
