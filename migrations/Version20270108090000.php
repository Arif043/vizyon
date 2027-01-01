<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Feature\Funnel\Model\{LegacyPages, PagePath};
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Gives every funnel its website pages: creates cms_funnel_pages, moves the texts of pages, hooks and sales into it and
 * then drops the former columns. Every step looks at the database as it is, so an interrupted run can be repeated.
 */
final class Version20270108090000 extends PrefixMigration
{
    use FunnelPageColumns;

    public function getDescription(): string { return 'Funnel pages with templates, addresses and hook deviations.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $exists = $this->tables('cms_funnel_pages');
        if (!$exists) $this->createPages();
        if (!in_array('page', $this->columns(), true) && !in_array('pagepath', $this->columns(), true) && !in_array('pages', $this->columns(), true)) return;
        if (in_array('page', $this->columns(), true) && in_array('pagepath', $this->columns(), true) && in_array('pages', $this->columns(), true)) $this->move($exists);
        $this->dropColumns();
    }

    private function move(bool $exists): void
    {
        $pages = $this->name('cms_funnel_pages'); $funnels = $this->name('cms_funnels');
        $stored = $exists ? $this->connection->fetchAllAssociative("SELECT funnel_id, role, locale, path FROM {$pages}") : [];
        $present = []; $taken = [];
        foreach ($stored as $row) { $present["{$row['funnel_id']} {$row['role']}"] = true; $taken["{$row['locale']} {$row['path']}"] = true; }
        $rows = $this->connection->fetchAllAssociative("SELECT * FROM {$funnels} ORDER BY createdAt, id");
        // Chosen addresses come first, so a suggested one never takes them.
        foreach ($rows as $row) if (($row['pagePath'] ?? '') !== '') $taken["{$row['locale']} {$row['pagePath']}"] ??= true;
        foreach ($rows as $row) if ($this->flag($row['requiresEmail'])) $this->funnel($row, $present, $taken);
    }

    private function funnel(array $row, array $present, array &$taken): void
    {
        $json = static fn (mixed $value): ?array => $value === null || $value === '' ? null : json_decode((string) $value, true);
        $funnel = ['title' => $row['title'], 'description' => (string) $row['description'], 'page' => $json($row['page']) ?? [], 'pagePath' => (string) $row['pagePath'],
            'pages' => $json($row['pages']) ?? [], 'hooks' => $json($row['hooks']) ?? [], 'application' => $json($row['application']), 'sale' => $json($row['sale'])];
        foreach (LegacyPages::of($funnel) as $role => $page) {
            if (isset($present["{$row['id']} {$role}"])) continue;
            $this->insert($row, $role, $page, $taken);
        }
        $update = [];
        if ($funnel['hooks'] !== []) $update['hooks'] = LegacyPages::hooks($funnel['hooks']);
        if ($funnel['sale'] !== null) $update['sale'] = LegacyPages::sale($funnel['sale']);
        foreach ($update as $column => $value) $this->addSql("UPDATE {$this->name('cms_funnels')} SET {$column} = ? WHERE id = ?", [$this->encode($value), $row['id']]);
    }

    private function insert(array $row, string $role, array $page, array &$taken): void
    {
        $path = $page['path'] !== '' && $page['path'] === $row['pagePath'] ? $page['path'] : '';
        if ($path === '') {
            $base = $page['path'] !== '' ? $page['path'] : PagePath::suggest($row['title'], $role); $path = $base;
            for ($number = 2; isset($taken["{$row['locale']} {$path}"]); $number++) $path = "{$base}-{$number}";
        }
        $taken["{$row['locale']} {$path}"] = true;
        $this->addSql("INSERT INTO {$this->name('cms_funnel_pages')} (id, funnel_id, role, template, locale, path, field_values, variants, seoTitle, seoDescription, updatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [substr(hash('sha256', "{$row['id']} {$role}"), 0, 32), $row['id'], $role, $page['template'], $row['locale'], $path,
                $this->encode((object) $page['values']), $this->encode((object) $page['variants']), mb_substr($page['seoTitle'], 0, 120),
                mb_substr($page['seoDescription'], 0, 300), $row['updatedAt']]);
    }

    private function createPages(): void
    {
        $table = new Table($this->name('cms_funnel_pages'));
        foreach (['id' => 32, 'funnel_id' => 32, 'role' => 12, 'template' => 80, 'locale' => 12] as $column => $length) $table->addColumn($column, 'string', ['length' => $length]);
        $table->addColumn('path', 'string', ['length' => 160, 'notnull' => false]);
        $table->addColumn('field_values', 'json');
        $table->addColumn('variants', 'json', ['notnull' => false]);
        $table->addColumn('seoTitle', 'string', ['length' => 120, 'default' => '']);
        $table->addColumn('seoDescription', 'string', ['length' => 300, 'default' => '']);
        $table->addColumn('updatedAt', 'datetime_immutable');
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['funnel_id', 'role'], $this->name('cms_funnel_page_role'));
        $table->addUniqueIndex(['locale', 'path'], $this->name('cms_funnel_page_path'));
        $table->addForeignKeyConstraint($this->name('cms_funnels'), ['funnel_id'], ['id'], ['onDelete' => 'CASCADE'], $this->name('cms_funnel_page_owner'));
        if ($this->platform instanceof AbstractMySQLPlatform) $this->matchCollation($table);
        foreach ($this->platform->getCreateTableSQL($table) as $sql) $this->addSql($sql);
    }

    /** The foreign key needs the character set and collation of the funnel ids. */
    private function matchCollation(Table $table): void
    {
        $found = $this->connection->fetchAssociative("SELECT CHARACTER_SET_NAME AS charset, COLLATION_NAME AS name FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'id'", [$this->name('cms_funnels')]);
        if ($found === false) return;
        $table->addOption('charset', $found['charset']); $table->addOption('collation', $found['name']);
    }

    private function encode(mixed $value): string { return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE); }

    private function flag(mixed $value): bool { return (bool) (int) $value; }
}
