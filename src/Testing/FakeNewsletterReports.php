<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Vizyon\Feature\Mail\Model\{AutomationFlow, NewsletterReport};
use Vizyon\Feature\Mail\Service\{NewsletterFailed, NewsletterReports};

/** Stands in for the reports of the newsletter service: returns what a test sets, or fails on demand. */
final class FakeNewsletterReports implements NewsletterReports
{
    /** @var list<NewsletterReport> */
    public array $automations = [];
    /** @var list<NewsletterReport> */
    public array $mails = [];
    /** @var list<NewsletterReport> */
    public array $tags = [];
    /** @var array<string, AutomationFlow> by automation id */
    public array $flows = [];
    public ?NewsletterFailed $flowFailure = null;
    public ?NewsletterFailed $tagFailure = null;
    public ?NewsletterFailed $failure = null;
    /** Number of fetches. */
    public int $fetches = 0;

    /** Starts configured; switch it off for an installation without Reach. */
    public function __construct(public bool $configured = true) {}

    /** See `$configured`. */
    public function configured(): bool { return $this->configured; }

    /** Returns `$automations` unless the service fails. */
    public function automations(): array
    {
        $this->fetches++;
        return $this->failure === null ? $this->automations : throw $this->failure;
    }

    /** Returns the flow set with `steps()`, else one without e-mails, unless the service or the steps fail. */
    public function flow(string $automationId): AutomationFlow
    {
        $failure = $this->failure ?? $this->flowFailure;
        return $failure === null ? $this->flows[$automationId] ?? new AutomationFlow() : throw $failure;
    }

    /** Sets what starts an automation and its e-mails in order. @param array<string, ?int> $waits e-mail id => minutes of waiting before it */
    public function steps(string $automationId, string $trigger, array $waits = []): void
    {
        $mails = [];
        foreach ($waits as $id => $wait) $mails[] = ['id' => (string) $id, 'wait' => $wait];
        $this->flows[$automationId] = new AutomationFlow($trigger, $mails);
    }

    /** Returns `$mails` unless the service fails. */
    public function mails(): array
    {
        return $this->failure === null ? $this->mails : throw $this->failure;
    }

    /** Returns `$tags` unless the service or the tag list fails. */
    public function tags(): array
    {
        $failure = $this->failure ?? $this->tagFailure;
        return $failure === null ? $this->tags : throw $failure;
    }

    /** Adds a tag of the service. */
    public function tag(string $id, string $name): void { $this->tags[] = new NewsletterReport($id, $name, []); }

    /** Adds an automation with its contact counts. */
    public function automation(string $id, string $name, int $started = 0, int $inProgress = 0, int $completed = 0, int $failed = 0): void
    {
        $this->automations[] = new NewsletterReport($id, $name, ['status' => 'active', 'started' => $started, 'inProgress' => $inProgress, 'completed' => $completed, 'failed' => $failed]);
    }

    /** Adds an automation e-mail with its statistics. */
    public function mail(string $id, string $subject, int $sent = 0, int $opened = 0, int $clicked = 0, int $unsubscribed = 0, int $bounced = 0): void
    {
        $this->mails[] = new NewsletterReport($id, $subject, ['sent' => $sent, 'delivered' => $sent - $bounced, 'bounced' => $bounced,
            'opened' => $opened, 'clicked' => $clicked, 'unsubscribed' => $unsubscribed], '2026-12-20T08:00:00Z');
    }

    /** Makes the service unavailable until `$failure` is set back to null. */
    public function fail(string $message = 'Hostinger Reach ist nicht erreichbar.'): void
    {
        $this->failure = new NewsletterFailed($message);
    }
}
