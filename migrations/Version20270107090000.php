<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Names the columns, indexes and foreign keys after what they point at (a funnel), and renames the stored identifiers of
 * the two funnel e-mails. No row is removed. Every statement is derived from the database as it is, so a run can resume.
 */
final class Version20270107090000 extends PrefixMigration
{
    /** table => [old column => new column] */
    private const COLUMNS = [
        'cms_funnel_setups' => ['offerId' => 'funnelId'], 'cms_funnel_days' => ['offerId' => 'funnelId'], 'cms_funnel_link_days' => ['offerId' => 'funnelId'],
        'cms_funnel_contacts' => ['offer_id' => 'funnel_id', 'offerTitle' => 'funnelTitle'], 'cms_funnel_media' => ['offer_id' => 'funnel_id'],
        'cms_applications' => ['offerId' => 'funnelId', 'offerTitle' => 'funnelTitle'], 'cms_orders' => ['offerId' => 'funnelId', 'offerTitle' => 'funnelTitle'],
        'cms_products' => ['fileOffer' => 'fileFunnel'],
    ];
    /** [table, old index, new index, new columns] */
    private const INDEXES = [
        ['cms_applications', 'cms_application_offer', 'cms_application_funnel', ['funnelId', 'createdAt']],
        ['cms_orders', 'cms_order_offer', 'cms_order_funnel', ['funnelId', 'createdAt']],
        ['cms_funnel_contacts', 'cms_funnel_contact_offer', 'cms_funnel_contact_funnel', ['funnel_id']],
    ];
    /** [table, old key, new key, column, new column, referenced table, ON DELETE] */
    private const KEYS = [
        ['cms_funnels', 'cms_download_offer_preview_media', 'cms_funnel_preview_media', 'preview_id', 'preview_id', 'cms_media', 'SET NULL'],
        ['cms_funnel_contacts', 'cms_download_lead_owner', 'cms_funnel_contact_owner', 'offer_id', 'funnel_id', 'cms_funnels', 'SET NULL'],
        ['cms_funnel_media', 'cms_download_offer_media_owner', 'cms_funnel_media_owner', 'offer_id', 'funnel_id', 'cms_funnels', 'CASCADE'],
        ['cms_funnel_media', 'cms_download_offer_media_file', 'cms_funnel_media_file', 'media_id', 'media_id', 'cms_media', ''],
    ];
    /** Stored e-mail identifiers: outbox purpose and key of the edited mail texts. */
    private const MAILS = ['download.confirm' => 'funnel.confirm', 'download.followup' => 'funnel.followup'];

    /** Describes the renaming. */
    public function getDescription(): string { return 'Rename offer columns, indexes and keys to funnel.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Renames columns, indexes, foreign keys and stored mail identifiers. */
    public function up(Schema $schema): void { $this->apply(false); }

    /** Restores the former names. */
    public function down(Schema $schema): void { $this->apply(true); }

    private function apply(bool $back): void
    {
        if ($this->mysql()) foreach (self::KEYS as $key) $this->dropKey($key, $back);
        $this->columns($back);
        foreach (self::INDEXES as [$table, $old, $new, $columns]) {
            $this->index($table, $back ? $new : $old, $back ? $old : $new, $back ? $this->former($table, $columns) : $columns, $back);
        }
        $this->joinIndex($back);
        foreach (self::KEYS as $key) $this->mysql() ? $this->addKey($key, $back) : $this->relabelKey($key, $back);
        $this->storedMails($back ? array_flip(self::MAILS) : self::MAILS);
    }

    private function columns(bool $back): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $present = $this->present($table);
            foreach ($columns as $old => $new) {
                [$from, $to] = $back ? [$new, $old] : [$old, $new];
                if (in_array(strtolower($from), $present, true)) $this->addSql("ALTER TABLE {$this->name($table)} RENAME COLUMN {$from} TO {$to}");
            }
        }
    }

    private function former(string $table, array $columns): array
    {
        $names = array_flip(self::COLUMNS[$table]);
        return array_map(static fn (string $column): string => $names[$column] ?? $column, $columns);
    }

    /** `$columns` are the names the columns have after this run. */
    private function index(string $table, string $from, string $to, array $columns, bool $back): void
    {
        $present = $this->indexes($table);
        [$old, $new] = [$this->name($from), $this->name($to)];
        if (!in_array(strtolower($old), $present, true)) return;
        $target = $this->name($table);
        if ($this->mysql()) { $this->addSql("ALTER TABLE {$target} RENAME INDEX {$old} TO {$new}"); return; }
        if (!in_array(strtolower($new), $present, true)) $this->addSql("CREATE INDEX {$new} ON {$target} (" . implode(', ', $columns) . ')');
        $this->addSql("DROP INDEX {$old}");
    }

    /** The index of the media relation carries a name Doctrine derives from table and column. */
    private function joinIndex(bool $back): void
    {
        $table = 'cms_funnel_media';
        [$from, $to] = $back ? ['funnel_id', 'offer_id'] : ['offer_id', 'funnel_id'];
        $present = $this->indexes($table);
        [$old, $new] = [$this->generated($table, $from), $this->generated($table, $to)];
        if (!in_array(strtolower($old), $present, true)) return;
        $target = $this->name($table);
        if ($this->mysql()) { $this->addSql("ALTER TABLE {$target} RENAME INDEX {$old} TO {$new}"); return; }
        if (!in_array(strtolower($new), $present, true)) $this->addSql("CREATE INDEX {$new} ON {$target} ({$to})");
        $this->addSql("DROP INDEX {$old}");
    }

    private function generated(string $table, string $column): string
    {
        $join = new Table($this->name($table)); $join->addColumn($column, 'string', ['length' => 32]); $join->addIndex([$column]);
        return array_values($join->getIndexes())[0]->getName();
    }

    private function dropKey(array $key, bool $back): void
    {
        [$table, $old, $new] = $key;
        $from = $this->name($back ? $new : $old);
        if (in_array(strtolower($from), $this->keys($table), true)) $this->addSql("ALTER TABLE {$this->name($table)} DROP FOREIGN KEY {$from}");
    }

    private function addKey(array $key, bool $back): void
    {
        [$table, $old, $new, $column, $renamed, $referenced, $delete] = $key;
        $to = $this->name($back ? $old : $new);
        if (in_array(strtolower($to), $this->keys($table), true)) return;
        $this->addSql("ALTER TABLE {$this->name($table)} ADD CONSTRAINT {$to} FOREIGN KEY (" . ($back ? $column : $renamed)
            . ") REFERENCES {$this->name($referenced)} (id)" . ($delete === '' ? '' : " ON DELETE {$delete}"));
    }

    /** SQLite cannot drop a constraint; its name is only text in the table definition. */
    private function relabelKey(array $key, bool $back): void
    {
        [$table, $old, $new] = $key;
        [$from, $to] = [$this->name($back ? $new : $old), $this->name($back ? $old : $new)];
        if (!in_array(strtolower($from), $this->keys($table), true)) return;
        $this->addSql('PRAGMA writable_schema = ON');
        $this->addSql("UPDATE sqlite_master SET sql = replace(sql, 'CONSTRAINT {$from} ', 'CONSTRAINT {$to} ') WHERE type = 'table' AND name = '{$this->name($table)}'");
        $this->addSql('PRAGMA writable_schema = RESET');
    }

    /** @param array<string, string> $names former => new identifier */
    private function storedMails(array $names): void
    {
        $this->outbox($names);
        $table = $this->name('cms_website_settings');
        if (!$this->connection->createSchemaManager()->tablesExist([$table])) return;
        foreach ($this->connection->fetchAllAssociative("SELECT id, mail_texts FROM {$table} WHERE mail_texts IS NOT NULL") as $row) {
            $texts = json_decode((string) $row['mail_texts'], true); $changed = false;
            foreach (is_array($texts) ? $texts : [] as $language => $mails) foreach ($names as $from => $to) {
                if (!is_array($mails) || !isset($texts[$language][$from])) continue;
                $texts[$language][$to] = $texts[$language][$from]; unset($texts[$language][$from]); $changed = true;
            }
            if ($changed) $this->addSql("UPDATE {$table} SET mail_texts = ? WHERE id = ?", [json_encode($texts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $row['id']]);
        }
    }

    private function outbox(array $names): void
    {
        $table = $this->name('cms_mail_outbox');
        if (!$this->connection->createSchemaManager()->tablesExist([$table])) return;
        foreach ($names as $from => $to) {
            $found = $this->connection->fetchOne("SELECT COUNT(*) FROM {$table} WHERE purpose = ?", [$from]);
            if ((int) $found > 0) $this->addSql("UPDATE {$table} SET purpose = ? WHERE purpose = ?", [$to, $from]);
        }
    }

    private function mysql(): bool { return $this->platform instanceof AbstractMySQLPlatform; }

    private function present(string $table): array
    {
        return array_map(static fn ($column): string => strtolower($column->getName()), array_values($this->connection->createSchemaManager()->listTableColumns($this->name($table))));
    }

    private function indexes(string $table): array
    {
        return array_map(static fn ($index): string => strtolower($index->getName()), array_values($this->connection->createSchemaManager()->listTableIndexes($this->name($table))));
    }

    private function keys(string $table): array
    {
        return array_map(static fn ($key): string => strtolower($key->getName()), array_values($this->connection->createSchemaManager()->listTableForeignKeys($this->name($table))));
    }
}
