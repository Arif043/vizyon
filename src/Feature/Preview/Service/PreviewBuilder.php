<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Preview\Model\{PreviewDocument, PreviewTarget, PreviewUploads};

/**
 * Strategy per editor: validates an unsaved editor payload exactly like its save, without writing,
 * and returns the website state it would produce.
 */
interface PreviewBuilder
{
    /** Throws the owning editor's ApiExceptions for access, conflicts and invalid fields. */
    public function build(User $actor, PreviewTarget $target, mixed $payload, PreviewUploads $uploads): PreviewDocument;
}
