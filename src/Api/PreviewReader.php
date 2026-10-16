<?php

declare(strict_types=1);

namespace Vizyon\Api;

/** Explicit draft-preview contract; not a public HTTP publishing endpoint. */
interface PreviewReader
{
    /** Returns a saved draft and its schema as presentation-independent data. */
    public function previewPage(string $key, string $locale): array;
}
