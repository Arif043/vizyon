<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/** A validated file in the private download storage; the storage name never reaches visitors. */
final readonly class StoredFile
{
    /** Describes one stored file by its random storage name and its public name and type. */
    public function __construct(public string $storageName, public string $fileName, public string $mimeType, public int $size) {}
}
