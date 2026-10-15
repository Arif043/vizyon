<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Vizyon\Feature\Auth\Model\User;

/** Holds a verified Bearer identity only for the duration of one HTTP request. */
final class RequestIdentity
{
    private ?User $user = null;
    /** Installs an identity verified by the API authentication middleware. */
    public function set(User $user): void { $this->user = $user; }
    /** Returns the request-local identity, never a session role claim. */
    public function user(): ?User { return $this->user; }
    /** Distinguishes verified Bearer requests from cookie authentication. */
    public function bearer(): bool { return $this->user !== null; }
    /** Prevents state leakage when application instances are reused. */
    public function clear(): void { $this->user = null; }
}
