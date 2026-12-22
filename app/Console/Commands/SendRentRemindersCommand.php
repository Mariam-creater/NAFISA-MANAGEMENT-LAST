<?php

namespace App\Console\Commands;

use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendRentRemindersCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'tenants:send-rent-reminders';

    /**
     * The console command description.
     */
    protected $description = 'Send automated 3-day rent due email reminders to Cyclemat Hostel tenants (deduplicated per due date)';

    /**
     * Execute the console command.
     */
    public function handle(NotificationService $notificationService): int
    {
        $this->info('Scanning Cyclemat Hostel tenants due in 3 days...');

        $summary = $notificationService->sendThreeDayRentReminders();

        $this->info("Target due date: {$summary['target_due_date']}");
        $this->info("Checked: {$summary['checked']} | Sent: {$summary['sent']} | Skipped (already sent/no email): {$summary['skipped']} | Failed: {$summary['failed']}");

        return Command::SUCCESS;
    }
}
