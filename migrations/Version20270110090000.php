<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Removes the bridge page: its pages and the media only they used, the setting of the hooks and the two counters.
 * Every step looks at the database as it is, so an interrupted run can be repeated. `down` restores the columns, not
 * the deleted pages, media, settings or numbers.
 */
final class Version20270110090000 extends PrefixMigration
{
    private const COLUMNS = ['bridgeViews', 'bridgeClicks'];

    public function getDescription(): string { return 'Remove bridge pages, their hook setting and counters.'; }

    /** MariaDB commits DDL implicitly; SQLite rebuilds the counter table and needs the transaction. */
    public function isTransactional(): bool { return !$this->platform instanceof AbstractMySQLPlatform; }

    public function up(Schema $schema): void
    {
        $this->removePages();
        $this->removeSetting();
        if (!$schema->hasTable($this->name('cms_funnel_days'))) return;
        $days = $schema->getTable($this->name('cms_funnel_days'));
        foreach (self::COLUMNS as $column) if ($days->hasColumn($column)) $days->dropColumn($column);
    }

    public function down(Schema $schema): void
    {
        if (!$schema->hasTable($this->name('cms_funnel_days'))) return;
        $days = $schema->getTable($this->name('cms_funnel_days'));
        foreach (self::COLUMNS as $column) if (!$days->hasColumn($column)) $days->addColumn($column, 'integer', ['default' => 0]);
    }

    /** The page goes last: until then a repeated run still finds its media. */
    private function removePages(): void
    {
        if (!$this->exists('cms_funnel_pages')) return;
        $pages = $this->name('cms_funnel_pages');
        foreach ($this->connection->fetchAllAssociative("SELECT id, funnel_id, field_values, variants FROM {$pages} WHERE role = 'bridge'") as $page) {
            $others = $this->connection->fetchAllAssociative("SELECT field_values, variants FROM {$pages} WHERE funnel_id = ? AND role <> 'bridge'", [$page['funnel_id']]);
            $kept = array_merge([], ...array_map($this->mediaIds(...), $others));
            foreach (array_diff($this->mediaIds($page), $kept) as $media) $this->release($page['funnel_id'], $media);
            $this->addSql("DELETE FROM {$pages} WHERE id = ?", [$page['id']]);
        }
    }

    /** The media worker deletes the files of media marked as "deleting". */
    private function release(string $funnel, string $media): void
    {
        $links = $this->name('cms_funnel_media');
        $this->addSql("UPDATE {$this->name('cms_media')} SET status = 'deleting' WHERE id = ? AND NOT EXISTS (SELECT 1 FROM {$links} WHERE media_id = ? AND funnel_id <> ?)",
            [$media, $media, $funnel]);
        $this->addSql("DELETE FROM {$links} WHERE funnel_id = ? AND media_id = ?", [$funnel, $media]);
    }

    /** @param array{field_values: ?string, variants: ?string} $page @return list<string> */
    private function mediaIds(array $page): array
    {
        $json = static fn (?string $value): array => (array) json_decode($value ?: '[]', true);
        return array_values(SectionDefaults::mediaIds([$json($page['field_values']), $json($page['variants'])]));
    }

    private function removeSetting(): void
    {
        if (!$this->exists('cms_funnels')) return;
        $funnels = $this->name('cms_funnels');
        foreach ($this->connection->fetchAllAssociative("SELECT id, hooks FROM {$funnels} WHERE hooks LIKE '%\"bridge\"%'") as $row) {
            $hooks = array_map(static fn (array $hook): array => array_diff_key($hook, ['bridge' => true]), json_decode($row['hooks'], true));
            $this->addSql("UPDATE {$funnels} SET hooks = ? WHERE id = ?", [json_encode($hooks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $row['id']]);
        }
    }

    private function exists(string $table): bool
    {
        return $this->connection->createSchemaManager()->tablesExist([$this->name($table)]);
    }
}
