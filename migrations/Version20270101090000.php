<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Hooks of funnels: heading and introduction become the standard hook, the second variant of a split test becomes the
 * hook "Variante B". Counters and contacts keep their hook instead of the variant; follows Version20261231120000.
 */
final class Version20270101090000 extends PrefixMigration
{
    private const STEPS = ['views', 'requests', 'confirmations', 'nextSteps', 'bookings', 'mails', 'unsubscribes', 'welcomeClicks'];
    /** Marks counters of deleted offers, which no funnel shows. */
    private const GONE = '-';

    /** Describes the change. */
    public function getDescription(): string { return 'Add funnel hooks and move the split-test variant into them.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the columns resumably; the data follows in postUp. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('hooks')) $offers->addColumn('hooks', 'json', ['notnull' => false]);
        if (!$offers->hasColumn('hookRandom')) $offers->addColumn('hookRandom', 'boolean', ['default' => false]);
        foreach (['cms_download_leads', 'cms_download_funnel_days'] as $name) {
            $table = $schema->getTable($this->name($name));
            if (!$table->hasColumn('hook')) $table->addColumn('hook', 'string', ['length' => 8, 'default' => '']);
        }
    }

    /** Creates the hooks and maps contacts and counters to them; repeating it changes nothing. */
    public function postUp(Schema $schema): void
    {
        $this->connection->transactional(function (): void {
            $map = $this->offers();
            $this->leads($map);
            $this->days($map);
        });
    }

    /** Drops the hooks; the standard texts stay in the page. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        foreach (['hooks', 'hookRandom'] as $column) if ($offers->hasColumn($column)) $offers->dropColumn($column);
        foreach (['cms_download_leads', 'cms_download_funnel_days'] as $name) {
            $table = $schema->getTable($this->name($name));
            if ($table->hasColumn('hook')) $table->dropColumn('hook');
        }
    }

    /** @return array<string, array{a: string, b: string}> per offer the hook of variant A and of variant B. */
    private function offers(): array
    {
        $table = $this->name('cms_download_offers'); $map = [];
        foreach ($this->connection->fetchAllAssociative("SELECT id, page, hooks FROM {$table}") as $row) {
            $hooks = json_decode((string) $row['hooks'], true) ?: $this->create($table, $row['id'], json_decode((string) $row['page'], true));
            $second = ($hooks[1]['name'] ?? '') === 'Variante B' ? $hooks[1]['id'] : $hooks[0]['id'];
            $map[$row['id']] = ['a' => $hooks[0]['id'], 'b' => $second];
        }
        return $map;
    }

    /** Stores the hooks of one offer; a funnel with a variant B keeps spreading its visitors. */
    private function create(string $table, string $id, ?array $page): array
    {
        $hook = static fn (string $name, string $heading, string $intro): array => ['id' => bin2hex(random_bytes(4)), 'name' => $name, 'heading' => $heading, 'intro' => $intro];
        $hooks = [$hook('Standard', $page['heading'] ?? '', $page['intro'] ?? '')];
        $tested = ($page['headingB'] ?? '') !== '' || ($page['introB'] ?? '') !== '';
        if ($tested) $hooks[] = $hook('Variante B', $page['headingB'] ?? '', $page['introB'] ?? '');
        if ($page !== null) unset($page['headingB'], $page['introB'], $page['testSince']);
        $this->connection->update($table, ['hooks' => json_encode($hooks, JSON_THROW_ON_ERROR), 'hookRandom' => $tested,
            'page' => $page === null ? null : json_encode($page, JSON_THROW_ON_ERROR)], ['id' => $id], ['hookRandom' => Types::BOOLEAN]);
        return $hooks;
    }

    /** Contacts of deleted offers keep no hook. */
    private function leads(array $map): void
    {
        $table = $this->name('cms_download_leads');
        foreach ($map as $offer => $hooks) {
            $this->connection->executeStatement("UPDATE {$table} SET hook = ? WHERE offer_id = ? AND hook = '' AND variant = 'b'", [$hooks['b'], $offer]);
            $this->connection->executeStatement("UPDATE {$table} SET hook = ? WHERE offer_id = ? AND hook = ''", [$hooks['a'], $offer]);
        }
    }

    /** Variant "b" counts for "Variante B", everything else for the standard hook; rows that now coincide are added up. */
    private function days(array $map): void
    {
        $table = $this->name('cms_download_funnel_days');
        foreach ($this->connection->fetchAllAssociative("SELECT * FROM {$table} WHERE hook = ''") as $row) {
            $hook = $map[$row['offerId']][$row['variant'] === 'b' ? 'b' : 'a'] ?? self::GONE;
            $same = $this->connection->fetchOne("SELECT id FROM {$table} WHERE offerId = ? AND day = ? AND origin = ? AND hook = ?",
                [$row['offerId'], $row['day'], $row['origin'], $hook]);
            if ($same === false) { $this->connection->update($table, ['hook' => $hook], ['id' => $row['id']]); continue; }
            $sums = implode(', ', array_map(static fn (string $step) => "{$step} = {$step} + " . (int) $row[$step], self::STEPS));
            $this->connection->executeStatement("UPDATE {$table} SET {$sums} WHERE id = ?", [$same]);
            $this->connection->delete($table, ['id' => $row['id']]);
        }
    }
}
