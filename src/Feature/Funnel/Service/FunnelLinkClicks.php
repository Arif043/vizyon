<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelSetup};
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Shared\Http\ApiException;

/** Follows a tracked link: the stored target only, so the address can never redirect anywhere a request names. */
final class FunnelLinkClicks
{
    /** Receives persistence, the per-address budget, the counter and the base path of the website. */
    public function __construct(private EntityManagerInterface $manager, private VisitorLimiter $limiter, private FunnelLinkCounter $counter, private string $basePath) {}

    /** Returns where to go and counts the click when the funnel is published and the address is within its budget. */
    public function follow(string $funnelId, string $linkId, string $address, bool $counts = true): string
    {
        $links = array_column($this->manager->find(FunnelSetup::class, $funnelId)?->links() ?? [], 'target', 'id');
        $target = $links[$linkId] ?? $this->emailLink($funnelId, $linkId) ?? throw new ApiException(404, 'link_not_found', 'Diesen Link gibt es nicht.');
        $published = $this->manager->find(Funnel::class, $funnelId)?->published() === true;
        if ($counts && $published && $this->limiter->view($address)) $this->counter->count($funnelId, $linkId);
        return str_starts_with($target, '/') ? $this->basePath . $target : $target;
    }

    /** The action link of an e-mail of the funnel's series, addressed by the start of its id. */
    private function emailLink(string $funnelId, string $linkId): ?string
    {
        foreach ($this->manager->find(Funnel::class, $funnelId)?->seriesEmails() ?? [] as $id) {
            if (substr($id, 0, 12) === $linkId) return $this->manager->find(Email::class, $id)?->link() ?: null;
        }
        return null;
    }
}
