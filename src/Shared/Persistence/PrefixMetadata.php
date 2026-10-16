<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ManyToManyOwningSideMapping;

/** Uses Doctrine's metadata event rather than rewriting generated SQL. */
final readonly class PrefixMetadata
{
    /** Receives the installation's validated namespace. */
    public function __construct(private TablePrefix $prefix) {}

    /** Covers entity tables, association tables and explicitly named indexes. */
    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        $table = $metadata->table;
        $table['name'] = $this->prefix->name($metadata->getTableName());
        foreach (['indexes', 'uniqueConstraints'] as $key) {
            if (isset($table[$key])) $table[$key] = array_combine(
                array_map($this->prefix->name(...), array_keys($table[$key])), array_values($table[$key]));
        }
        $metadata->setPrimaryTable($table);
        foreach ($metadata->associationMappings as $mapping) {
            if ($mapping instanceof ManyToManyOwningSideMapping) $mapping->joinTable->name = $this->prefix->name($mapping->joinTable->name);
        }
    }
}
