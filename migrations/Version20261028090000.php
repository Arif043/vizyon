<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Replaces account email addresses with unique canonical usernames, preserving identity IDs. */
final class Version20261028090000 extends AbstractMigration
{
    /** Explains the data-preserving identity conversion and deliberate email removal. */
    public function getDescription(): string { return 'Migrate account email local parts to unique usernames and remove stored account emails.'; }
    /** MariaDB DDL commits implicitly; every phase supports restarting after interruption. */
    public function isTransactional(): bool { return false; }
    /** Adds the destination, backfills through parameterized Doctrine queries, then removes emails. */
    public function up(Schema $schema): void
    {
        $before = $schema->getTable($this->name('auth_users'));
        if (!$before->hasColumn('email')) {
            $after = clone $before; $after->getColumn('username')->setNotnull(true);
            if (!$after->hasIndex($this->name('auth_users_username_unique'))) $after->addUniqueIndex(['username'], $this->name('auth_users_username_unique'));
            $this->alter($before, $after); return;
        }
        $intermediate = clone $before;
        if (!$intermediate->hasColumn('username')) $intermediate->addColumn('username', 'string', ['length' => 64, 'notnull' => false]);
        $this->alter($before, $intermediate);
        $rows = $this->connection->createQueryBuilder()->select('id', 'email')->from($this->name('auth_users'))->orderBy('id', 'ASC')->executeQuery()->fetchAllAssociative();
        foreach (self::usernames($rows) as $id => $username) {
            $query = $this->connection->createQueryBuilder()->update($this->name('auth_users'))->set('username', ':username')->where('id = :id');
            $this->addSql($query->getSQL(), ['username' => $username, 'id' => $id]);
        }
        $after = clone $intermediate;
        foreach ($after->getIndexes() as $index) if (in_array('email', $index->getColumns(), true)) $after->dropIndex($index->getName());
        $after->dropColumn('email'); $after->getColumn('username')->setNotnull(true);
        if (!$after->hasIndex($this->name('auth_users_username_unique'))) $after->addUniqueIndex(['username'], $this->name('auth_users_username_unique'));
        $this->alter($intermediate, $after);
    }
    /** Stable ID ordering and deterministic suffixes avoid collisions without dropping any account. */
    public static function usernames(array $rows): array
    {
        usort($rows, static fn ($a, $b) => (int) $a['id'] <=> (int) $b['id']);
        $used = []; $result = [];
        foreach ($rows as $row) {
            $base = strtolower(explode('@', $row['email'], 2)[0]);
            $base = trim(preg_replace('/[^a-z0-9._-]+/', '-', $base), '._-');
            $base = strlen($base) < 3 ? 'user-' . $row['id'] : substr($base, 0, 64);
            $candidate = $base; $counter = 0;
            while (isset($used[$candidate])) {
                $suffix = '-' . $row['id'] . (++$counter > 1 ? '-' . $counter : '');
                $candidate = substr($base, 0, 64 - strlen($suffix)) . $suffix;
            }
            $used[$candidate] = true; $result[(int) $row['id']] = $candidate;
        }
        return $result;
    }
    private function alter(Table $before, Table $after): void
    {
        $diff = $this->connection->createSchemaManager()->createComparator()->compareTables($before, $after);
        foreach ($this->platform->getAlterTableSQL($diff) as $sql) $this->addSql($sql);
    }
    /** Original addresses cannot be reconstructed: restoration requires the pre-migration backup. */
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Account email addresses were removed. Restore the verified pre-migration backup to recover them.'); }
}
