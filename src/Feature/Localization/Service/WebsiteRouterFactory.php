<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Service;

use Vizyon\Feature\Localization\Model\WebsitePagePaths;
use Vizyon\Shared\Http\ApiException;

/** Builds frontend routers exclusively from the published local routing file. */
final class WebsiteRouterFactory
{
    /** Receives file persistence without a GeneralService or EntityManager dependency. */
    public function __construct(private RoutingSnapshotStore $store) {}

    /** Expects page definitions already filtered to publicly available translations. */
    public function create(array $pages): WebsiteRouter
    {
        $snapshot = $this->store->read();
        if (WebsitePagePaths::fromDefinitions($pages) !== $snapshot->pages) {
            throw new ApiException(503, 'routing_outdated', 'Die Seitenkonfiguration wurde geändert. Bitte das Website-Routing neu veröffentlichen lassen.');
        }
        return $snapshot->router();
    }
}
