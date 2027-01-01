<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

/** Names the files that anyone may download without an e-mail address; whoever offers them implements this. */
interface FreeDownloads
{
    /** Counts the download and returns path, name and type of the file; 404 when it is not freely available. */
    public function free(string $id): array;
}
