<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Vizyon\Shared\Http\ApiException;
use Vizyon\Feature\Content\Model\ElementCompleteness;

/** Applies config-defined completeness requirements only at publication time. */
final class PublicationRules
{
    /** Empty drafts remain valid; live posts need text and all required configured values. */
    public static function check(array $definitions, array $values, string $body): void
    {
        $errors = trim($body) === '' ? ['body' => 'Bitte vor der Veröffentlichung einen Beitragstext eingeben.'] : [];
        $errors += ElementCompleteness::errors($definitions, $values, 'Dieses Feld ist bei Veröffentlichung erforderlich.');
        if ($errors) throw new ApiException(422, 'blog_incomplete', 'Bitte die Pflichtfelder vor der Veröffentlichung ergänzen.', $errors);
    }
}
