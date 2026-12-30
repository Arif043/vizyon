<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Throwable;
use Vizyon\Feature\Mail\Service\MailTask;

/** A `mail.tasks` entry that counts its runs and fails on demand. */
final class FakeMailTask implements MailTask
{
    public int $runs = 0;

    /** `{runs}` in the line is replaced by the number of runs; with a failure every run throws it. */
    public function __construct(private string $line = 'Task ran {runs}.', public ?Throwable $failure = null) {}

    /** Counts the run and returns the output line. */
    public function run(): string
    {
        $this->runs++;
        if ($this->failure !== null) throw $this->failure;
        return str_replace('{runs}', (string) $this->runs, $this->line);
    }
}
