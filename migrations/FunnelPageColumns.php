<?php

declare(strict_types=1);

namespace App\Migrations;

/** The former page columns of cms_funnels and the way back, for Version20270108090000. */
trait FunnelPageColumns
{
    /** Restores the former columns from the pages and drops the table. */
    public function down(\Doctrine\DBAL\Schema\Schema $schema): void
    {
        $this->restoreColumns();
        if (!$this->tables('cms_funnel_pages')) return;
        $this->restoreTexts();
        $this->addSql("DROP TABLE {$this->name('cms_funnel_pages')}");
    }

    private function dropColumns(): void
    {
        $table = $this->name('cms_funnels'); $index = $this->name('cms_funnel_page');
        $indexes = array_map(static fn ($item): string => strtolower($item->getName()), array_values($this->connection->createSchemaManager()->listTableIndexes($table)));
        if (in_array(strtolower($index), $indexes, true)) {
            $this->addSql($this->platform instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform ? "DROP INDEX {$index} ON {$table}" : "DROP INDEX {$index}");
        }
        foreach (['page', 'pagePath', 'pages'] as $column) {
            if (in_array(strtolower($column), $this->columns(), true)) $this->addSql("ALTER TABLE {$table} DROP COLUMN {$column}");
        }
    }

    private function restoreColumns(): void
    {
        $table = $this->name('cms_funnels');
        $json = $this->platform->getJsonTypeDeclarationSQL([]);
        $columns = ['pagePath' => "VARCHAR(160) DEFAULT '' NOT NULL", 'page' => "{$json} DEFAULT NULL", 'pages' => "{$json} DEFAULT NULL"];
        $present = $this->columns();
        foreach ($columns as $column => $type) if (!in_array(strtolower($column), $present, true)) $this->addSql("ALTER TABLE {$table} ADD COLUMN {$column} {$type}");
        $index = $this->name('cms_funnel_page');
        $indexes = array_map(static fn ($item): string => strtolower($item->getName()), array_values($this->connection->createSchemaManager()->listTableIndexes($table)));
        if (!in_array(strtolower($index), $indexes, true)) $this->addSql("CREATE INDEX {$index} ON {$table} (locale, pagePath)");
    }

    /** The texts and addresses of the pages return to the funnel. */
    private function restoreTexts(): void
    {
        $funnels = [];
        foreach ($this->connection->fetchAllAssociative("SELECT * FROM {$this->name('cms_funnel_pages')}") as $page) {
            $page['values'] = json_decode((string) $page['field_values'], true) ?: [];
            $page['variants'] = json_decode((string) $page['variants'], true) ?: [];
            $funnels[$page['funnel_id']][$page['role']] = $page;
        }
        foreach ($funnels as $id => $pages) $this->restoreFunnel((string) $id, $pages);
    }

    private function restoreFunnel(string $id, array $pages): void
    {
        $funnel = $this->connection->fetchAssociative("SELECT hooks, sale FROM {$this->name('cms_funnels')} WHERE id = ?", [$id]);
        if ($funnel === false) return;
        $json = static fn (mixed $value): ?array => $value === null || $value === '' ? null : json_decode((string) $value, true);
        $restored = \Vizyon\Feature\Funnel\Model\LegacyPages::restore($json($funnel['hooks']) ?? [], $json($funnel['sale']), $pages);
        $set = ['hooks' => $restored['hooks'], 'pages' => $restored['pages']];
        if ($restored['sale'] !== null) $set['sale'] = $restored['sale'];
        $entry = $pages['optin'] ?? $pages['sales'] ?? null;
        if ($entry !== null) [$set['page'], $set['pagePath']] = [$this->formerPage($entry), (string) $entry['path']];
        foreach ($set as $column => $value) $this->addSql("UPDATE {$this->name('cms_funnels')} SET {$column} = ? WHERE id = ?",
            [is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id]);
    }

    private function formerPage(array $page): array
    {
        $text = static fn (string $key): string => (string) ($page['values'][$key] ?? '');
        return ['enabled' => true, 'path' => (string) $page['path'], 'title' => $page['seoTitle'], 'description' => $page['seoDescription'],
            'eyebrow' => $text('eyebrow'), 'heading' => $text('heading'), 'intro' => $text('intro'),
            'contents' => array_values(array_filter(explode("\n", $text('contents')))), 'facts' => $text('facts')];
    }

    private function tables(string $table): bool
    {
        return $this->connection->createSchemaManager()->tablesExist([$this->name($table)]);
    }

    private function columns(): array
    {
        return array_map(static fn ($column): string => strtolower($column->getName()), array_values($this->connection->createSchemaManager()->listTableColumns($this->name('cms_funnels'))));
    }
}
