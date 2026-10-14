<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Doctrine\ORM\EntityRepository;

/** Fetches metadata for the selected editing language in one query. */
final class PageDraftRepository extends EntityRepository
{
    /** Indexes draft rows by their stable config key. */
    public function forLocale(string $locale): array
    {
        $result = [];
        foreach ($this->findBy(['locale' => $locale]) as $draft) $result[$draft->pageKey()] = $draft;
        return $result;
    }
}
