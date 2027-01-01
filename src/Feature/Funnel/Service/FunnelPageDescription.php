<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\{Funnel, PageRole};

/** The pages of one funnel as the dashboard shows them. */
final class FunnelPageDescription
{
    public function __construct(private FunnelPages $pages) {}

    /** @return array{pages: list<array>, roles: array{required: list<string>, optional: list<string>}, media: list<array>} */
    public function of(Funnel $funnel): array
    {
        $missing = $this->pages->missing($funnel); $pages = [];
        foreach ($this->pages->of($funnel) as $role => $page) {
            $pages[] = [...$page->view(), 'template' => $this->pages->template($page)[0], 'url' => $this->pages->publicPath($funnel, $role), 'missing' => $missing[$role] ?? []];
        }
        return ['pages' => $pages, 'roles' => ['required' => PageRole::required($funnel), 'optional' => PageRole::optional($funnel)],
            'media' => PageMedia::view($funnel)];
    }
}
