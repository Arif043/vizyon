<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Download\Service\DownloadRateLimiter;
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Shared\Http\ApiException;

/** Follows a tracked link: the stored target only, so the address can never redirect anywhere a request names. */
final class FunnelLinkClicks
{
    /** Receives persistence, the per-address budget, the counter and the base path of the website. */
    public function __construct(private EntityManagerInterface $manager, private DownloadRateLimiter $limiter, private FunnelLinkCounter $counter, private string $basePath) {}

    /** Returns where to go and counts the click when the offer is published and the address is within its budget. */
    public function follow(string $offerId, string $linkId, string $address, bool $counts = true): string
    {
        $links = array_column($this->manager->find(Funnel::class, $offerId)?->links() ?? [], 'target', 'id');
        $target = $links[$linkId] ?? $this->emailLink($offerId, $linkId) ?? throw new ApiException(404, 'link_not_found', 'Diesen Link gibt es nicht.');
        $published = $this->manager->find(DownloadOffer::class, $offerId)?->published() === true;
        if ($counts && $published && $this->limiter->view($address)) $this->counter->count($offerId, $linkId);
        return str_starts_with($target, '/') ? $this->basePath . $target : $target;
    }

    /** The action link of an e-mail of the funnel's series, addressed by the start of its id. */
    private function emailLink(string $offerId, string $linkId): ?string
    {
        foreach ($this->manager->find(DownloadOffer::class, $offerId)?->seriesEmails() ?? [] as $id) {
            if (substr($id, 0, 12) === $linkId) return $this->manager->find(Email::class, $id)?->link() ?: null;
        }
        return null;
    }
}
