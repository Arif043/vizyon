<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Vizyon\Feature\Mail\Model\DeliveryEvent;

/** Translates the reports of one sending service (its webhook body) into delivery events. */
interface DeliveryFeedback
{
    /**
     * Reads one webhook body; reports that need no reaction (delivered, opened, temporary errors) are left out.
     * @return list<DeliveryEvent>
     * @throws \InvalidArgumentException when the body is not what the service sends.
     */
    public function events(string $body): array;
}
