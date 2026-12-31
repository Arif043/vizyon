<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use DateTimeImmutable;
use Vizyon\Feature\Mail\Model\DeliveryEvent;

/** A feature's reaction to a delivery event, for example ending a series; register it with the container tag `mail.feedback`. */
interface DeliveryListener
{
    /** Reacts without flushing; the caller flushes once for all listeners. */
    public function delivery(DeliveryEvent $event, DateTimeImmutable $now): void;
}
