<?php

namespace App\Console\Commands;

use App\Support\SignupReminders;
use Illuminate\Console\Command;

/**
 * Up to three emails for a signup that stopped before paying (App\Support\SignupReminders). Hourly, from the
 * scheduler; --dry lists who would get which email and sends nothing.
 */
class SignupRemindCommand extends Command
{
    protected $signature = 'signup:remind {--dry : list who would get an email, send nothing}';

    protected $description = 'Remind signups that stopped before paying (three times at most)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $rows = SignupReminders::run($dry);
        foreach ($rows as $r) {
            $this->line(sprintf('user %d  email %d  %s', $r['user'], $r['step'], $dry ? 'would send' : ($r['sent'] ? 'sent' : 'NOT sent')));
        }
        $this->info(count($rows) . ' email' . (count($rows) === 1 ? '' : 's') . ($dry ? ' due (dry run).' : ' handled.'));

        return self::SUCCESS;
    }
}
