<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Names the tables after what they hold: a funnel is no "download offer". Renames only, so every row stays; columns
 * and foreign key names are unchanged. The companion table "cms_funnels" moves away first to free the name.
 */
final class Version20270106090000 extends PrefixMigration
{
    private const SETUPS = ['cms_funnels', 'cms_funnel_setups'];
    private const FUNNELS = ['cms_download_offers', 'cms_funnels'];
    /** Old and new table with their indexes: [old name, new name, columns, unique]. */
    private const TABLES = [
        ['cms_download_leads', 'cms_funnel_contacts', [
            ['cms_download_lead_token', 'cms_funnel_contact_token', ['tokenHash'], true],
            ['cms_download_lead_request', 'cms_funnel_contact_request', ['requestId'], true],
            ['cms_download_lead_email', 'cms_funnel_contact_email', ['email'], false],
            ['cms_download_lead_requested', 'cms_funnel_contact_requested', ['requestedAt'], false],
            ['cms_download_lead_offer', 'cms_funnel_contact_offer', ['offer_id'], false],
            ['cms_download_lead_series', 'cms_funnel_contact_series', ['seriesNextAt'], false],
            ['cms_download_lead_unsubscribe', 'cms_funnel_contact_unsubscribe', ['unsubscribeHash'], true]]],
        ['cms_download_funnel_days', 'cms_funnel_days', [['cms_download_funnel_day', 'cms_funnel_day', ['offerId', 'day', 'hook', 'origin'], true]]],
        ['cms_download_offer_media', 'cms_funnel_media', []],
    ];
    private const FUNNEL_INDEXES = [
        ['cms_download_offer_public', 'cms_funnel_public', ['locale', 'published'], false],
        ['cms_download_offer_preview', 'cms_funnel_preview', ['preview_id'], false],
        ['cms_download_offer_page', 'cms_funnel_page', ['locale', 'pagePath'], false],
    ];

    /** Describes the renaming. */
    public function getDescription(): string { return 'Rename the download offer tables to funnel tables.'; }

    /** MariaDB commits DDL implicitly; every step is derived from the tables as they are, so a run can resume. */
    public function isTransactional(): bool { return false; }

    /** Frees "cms_funnels", then renames the four other tables and their indexes. */
    public function up(Schema $schema): void
    {
        if ($this->holdsSetups()) $this->rename(...array_map($this->name(...), self::SETUPS));
        $this->move(self::FUNNELS, self::FUNNEL_INDEXES, $this->exists(self::FUNNELS[0]) ? self::FUNNELS[0] : self::FUNNELS[1]);
        foreach (self::TABLES as [$old, $new, $indexes]) $this->move([$old, $new], $indexes, $this->exists($old) ? $old : $new);
        $this->joinIndexes(self::TABLES[2][0], self::TABLES[2][1]);
    }

    /** Restores the former names in the reverse order. */
    public function down(Schema $schema): void
    {
        foreach (self::TABLES as [$old, $new, $indexes]) $this->move([$new, $old], $this->reversed($indexes), $this->exists($new) ? $new : $old);
        $this->joinIndexes(self::TABLES[2][1], self::TABLES[2][0]);
        [$old, $new] = self::FUNNELS;
        $current = $this->exists($old) ? $old : ($this->exists($new) && !$this->holdsSetups() ? $new : null);
        if ($current !== null) $this->move([$new, $old], $this->reversed(self::FUNNEL_INDEXES), $current);
        if ($this->exists(self::SETUPS[1])) $this->rename($this->name(self::SETUPS[1]), $this->name(self::SETUPS[0]));
    }

    private function holdsSetups(): bool
    {
        if (!$this->exists(self::SETUPS[0])) return false;
        $columns = $this->connection->createSchemaManager()->listTableColumns($this->name(self::SETUPS[0]));
        return in_array('offerid', array_map(static fn ($column): string => strtolower($column->getName()), $columns), true);
    }

    /** Renames a table unless done, then its indexes; `$current` is the name it has before this run. */
    private function move(array $names, array $indexes, string $current): void
    {
        [$from, $to] = $names;
        if (!$this->exists($current)) return;
        if ($current === $from) $this->rename($this->name($from), $this->name($to));
        $present = $this->indexes($current);
        foreach ($indexes as [$old, $new, $columns, $unique]) {
            $this->renameIndex($this->name($to), $present, $this->name($old), $this->name($new), $columns, $unique);
        }
    }

    /** The indexes of the media relation carry names Doctrine derives from table and column. */
    private function joinIndexes(string $from, string $to): void
    {
        $current = $this->exists($from) ? $from : $to;
        if (!$this->exists($current)) return;
        $present = $this->indexes($current);
        foreach (['offer_id', 'media_id'] as $column) {
            $this->renameIndex($this->name($to), $present, $this->generated($from, $column), $this->generated($to, $column), [$column], false);
        }
    }

    private function generated(string $table, string $column): string
    {
        $join = new Table($this->name($table)); $join->addColumn($column, 'string', ['length' => 32]); $join->addIndex([$column]);
        return array_values($join->getIndexes())[0]->getName();
    }

    /** @param list<string> $present lower-case index names of the table before this run */
    private function renameIndex(string $table, array $present, string $old, string $new, array $columns, bool $unique): void
    {
        if (!in_array(strtolower($old), $present, true)) return;
        if ($this->platform instanceof AbstractMySQLPlatform) { $this->addSql("ALTER TABLE {$table} RENAME INDEX {$old} TO {$new}"); return; }
        if (!in_array(strtolower($new), $present, true)) {
            $this->addSql(($unique ? 'CREATE UNIQUE INDEX ' : 'CREATE INDEX ') . "{$new} ON {$table} (" . implode(', ', $columns) . ')');
        }
        $this->addSql("DROP INDEX {$old}");
    }

    private function reversed(array $indexes): array
    {
        return array_map(static fn (array $index): array => [$index[1], $index[0], $index[2], $index[3]], $indexes);
    }

    private function indexes(string $table): array
    {
        return array_map('strtolower', array_keys($this->connection->createSchemaManager()->listTableIndexes($this->name($table))));
    }

    private function exists(string $table): bool
    {
        return $this->connection->createSchemaManager()->tablesExist([$this->name($table)]);
    }

    private function rename(string $from, string $to): void
    {
        $this->addSql("ALTER TABLE {$from} RENAME TO {$to}");
    }
}
