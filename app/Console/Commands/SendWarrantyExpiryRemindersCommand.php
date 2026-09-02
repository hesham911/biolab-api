<?php

namespace App\Console\Commands;

use App\Models\ProductSerial;
use App\Notifications\V1\Serials\WarrantyExpiryReminderNotification;
use App\Support\BusinessTime;
use Illuminate\Console\Command;

class SendWarrantyExpiryRemindersCommand extends Command
{
    protected $signature = 'serials:send-warranty-reminders';

    protected $description = 'Send warranty expiry reminder notifications to customers (30 days and 1 day before expiry)';

    public function handle(): int
    {
        foreach ([30, 1] as $days) {
            // warranty_end_at is a Yemen business-calendar date, so "in N days"
            // must be measured from today in Yemen, not from today in UTC.
            $targetDate = BusinessTime::dateInDays($days);

            ProductSerial::query()
                ->whereDate('warranty_end_at', $targetDate)
                ->whereNotNull('organization_id')
                ->with(['product', 'organization.customers.employee'])
                ->chunk(100, function ($serials) use ($days) {
                    foreach ($serials as $serial) {
                        foreach ($serial->organization->customers as $customer) {
                            if ($customer->employee?->email) {
                                $customer->notify(
                                    new WarrantyExpiryReminderNotification($serial, $days)
                                );
                            }
                        }
                    }
                });

            $this->info("Processed warranty reminders for serials expiring in {$days} day(s) on {$targetDate}.");
        }

        return self::SUCCESS;
    }
}
