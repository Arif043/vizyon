<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Service;

use Vizyon\Feature\General\Service\GeneralService;

/** Builds frontend routers using the current persisted website language policy. */
final class WebsiteRouterFactory
{
    /** Receives website preferences through the existing application service. */
    public function __construct(private GeneralService $general) {}

    /** Expects page definitions already filtered to publicly available translations. */
    public function create(array $pages): WebsiteRouter
    {
        return new WebsiteRouter($this->general->get()->presentation(), $pages);
    }
}
