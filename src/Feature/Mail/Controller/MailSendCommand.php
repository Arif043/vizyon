<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Controller;

use RuntimeException;
use Vizyon\Feature\Mail\Service\MailOutbox;

/** CLI entry for cron: `vizyon mail:send` delivers due e-mails once; `--status` only reports. */
final class MailSendCommand
{
    /** Receives the outbox and the private directory for the run lock. */
    public function __construct(private readonly MailOutbox $outbox, private readonly string $directory) {}

    /** Returns the exit code; parallel runs end quietly so a slow run never piles up behind cron. */
    public function run(array $arguments, $output): int
    {
        if (in_array('--status', $arguments, true)) return $this->status($output);
        $lock = $this->lock();
        if ($lock === null) {
            fwrite($output, "mail:send is already running.\n");
            return 0;
        }
        try {
            $result = $this->outbox->deliverDue();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        if (!$this->outbox->status()['configured']) fwrite($output, "Warning: MAIL_SMTP_HOST is not set; e-mails stay queued.\n");
        fwrite($output, sprintf("Sent %d, retry later %d, failed %d, recovered %d.\n", $result['sent'], $result['retry'], $result['failed'], $result['recovered']));
        return 0;
    }

    private function status($output): int
    {
        $status = $this->outbox->status();
        fwrite($output, 'SMTP: ' . ($status['configured'] ? 'configured' : 'not configured') . "\n");
        foreach ($status['counts'] as $state => $count) fwrite($output, "{$state}: {$count}\n");
        return 0;
    }

    /** @return resource|null */
    private function lock()
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Mail directory is unavailable.');
        }
        $lock = fopen($this->directory . '/send.lock', 'c');
        if ($lock === false) throw new RuntimeException('Mail lock is unavailable.');
        if (flock($lock, LOCK_EX | LOCK_NB)) return $lock;
        fclose($lock);
        return null;
    }
}
