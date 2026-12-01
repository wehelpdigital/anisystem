<?php

namespace App\Console\Commands;

use App\Support\ConfirmReminders;
use Illuminate\Console\Command;

/**
 * Up to three "confirm your email" reminders for an address never confirmed
 * (App\Support\ConfirmReminders). Hourly, from the scheduler; --dry lists who
 * would get which reminder and sends nothing.
 */
class ConfirmRemindCommand extends Command
{
    protected $signature = 'verify:remind {--dry : list who would get a reminder, send nothing}';

    protected $description = 'Remind unconfirmed signups to confirm their email (three times at most)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $rows = ConfirmReminders::run($dry);
        foreach ($rows as $r) {
            $this->line(sprintf('user %d  reminder %d  %s', $r['user'], $r['step'], $dry ? 'would send' : ($r['sent'] ? 'sent' : 'NOT sent')));
        }
        $this->info(count($rows) . ' reminder' . (count($rows) === 1 ? '' : 's') . ($dry ? ' due (dry run).' : ' handled.'));

        return self::SUCCESS;
    }
}
