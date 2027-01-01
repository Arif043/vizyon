<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Model;

use Vizyon\Feature\Appointment\Model\Utc;

/** Read access to an order. */
trait OrderViews
{
    public function id(): ?int { return $this->id; }
    public function funnelId(): string { return $this->funnelId; }
    public function funnelTitle(): string { return $this->funnelTitle; }
    public function locale(): string { return $this->locale; }
    public function email(): string { return $this->email; }
    public function name(): string { return $this->name; }
    public function kind(): string { return $this->kind; }
    public function parentId(): ?int { return $this->parentId; }
    public function items(): array { return $this->items; }
    public function cents(): int { return $this->cents; }
    public function currency(): string { return $this->currency; }
    public function paid(): bool { return $this->status === 'paid'; }
    public function reference(): string { return $this->reference; }
    public function seed(): string { return $this->seed; }
    public function originKey(): string { return $this->originKey; }
    public function hook(): string { return $this->hook; }
    public function consent(): array { return $this->consent; }
    public function upsellDeclined(): bool { return $this->upsellDeclined; }
    public function test(): bool { return $this->test; }

    /** Management and export view; checkout and token identities stay inside. */
    public function view(): array
    {
        $date = static fn ($value): ?string => $value === null ? null : Utc::of($value)->format(DATE_ATOM);
        return ['id' => $this->id, 'funnelId' => $this->funnelId, 'funnelTitle' => $this->funnelTitle, 'email' => $this->email, 'name' => $this->name,
            'kind' => $this->kind, 'parentId' => $this->parentId, 'items' => $this->items, 'cents' => $this->cents, 'refunded' => $this->refunded,
            'currency' => $this->currency, 'status' => $this->status, 'origin' => $this->originKey, 'hook' => $this->hook, 'test' => $this->test,
            'newsletter' => ($this->consent['newsletter'] ?? false) === true, 'createdAt' => $date($this->createdAt), 'paidAt' => $date($this->paidAt)];
    }
}
