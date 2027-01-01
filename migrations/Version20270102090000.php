<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Reusable e-mails: the texts of follow-up series and their drafts move into `cms_emails` and funnels refer to them.
 * Also the content pages of funnel steps and their view counters.
 */
final class Version20270102090000 extends PrefixMigration
{
    /** Describes the change. */
    public function getDescription(): string { return 'Reusable e-mails, content pages of funnel steps and page view counters.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds table and columns resumably; the data follows in postUp. */
    public function up(Schema $schema): void
    {
        $this->emails($schema);
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('pages')) $offers->addColumn('pages', 'json', ['notnull' => false]);
        $days = $schema->getTable($this->name('cms_download_funnel_days'));
        foreach (['welcomeViews', 'thanksViews'] as $column) if (!$days->hasColumn($column)) $days->addColumn($column, 'integer', ['default' => 0]);
    }

    /** Moves the texts into e-mails; repeating it changes nothing. */
    public function postUp(Schema $schema): void
    {
        $this->connection->transactional(function (): void {
            $this->series();
            $this->drafts();
        });
    }

    /** Writes the texts back into the funnels, then drops what this migration added. */
    public function preDown(Schema $schema): void
    {
        if (!$this->connection->createSchemaManager()->tablesExist([$this->name('cms_emails')])) return;
        $this->connection->transactional(function (): void {
            $this->restore('cms_download_offers', 'id', 'series');
            $this->restore('cms_funnels', 'offerId', 'loose');
        });
    }

    /** Drops table and columns. */
    public function down(Schema $schema): void
    {
        if ($schema->hasTable($this->name('cms_emails'))) $schema->dropTable($this->name('cms_emails'));
        $columns = ['cms_download_offers' => ['pages'], 'cms_download_funnel_days' => ['welcomeViews', 'thanksViews']];
        foreach ($columns as $name => $list) {
            $table = $schema->getTable($this->name($name));
            foreach ($list as $column) if ($table->hasColumn($column)) $table->dropColumn($column);
        }
    }

    private function emails(Schema $schema): void
    {
        if ($schema->hasTable($this->name('cms_emails'))) return;
        $table = $schema->createTable($this->name('cms_emails'));
        $table->addColumn('id', 'string', ['length' => 32]);
        $table->addColumn('name', 'string', ['length' => 120]);
        $table->addColumn('subject', 'string', ['length' => 200]);
        $table->addColumn('body', 'text');
        $table->addColumn('link', 'string', ['length' => 500, 'default' => '']);
        $table->addColumn('updatedAt', 'datetime_immutable');
        $table->addColumn('version', 'integer', ['default' => 1]);
        $table->setPrimaryKey(['id']);
    }

    private function series(): void
    {
        $table = $this->name('cms_download_offers');
        foreach ($this->connection->fetchAllAssociative("SELECT id, title, series FROM {$table} WHERE series IS NOT NULL") as $row) {
            $series = json_decode((string) $row['series'], true);
            $mails = $this->convert($series['mails'] ?? [], $row['title'], 'E-Mail');
            if ($mails === null) continue;
            $this->connection->update($table, ['series' => json_encode([...$series, 'mails' => $mails], JSON_THROW_ON_ERROR)], ['id' => $row['id']]);
        }
    }

    private function drafts(): void
    {
        $table = $this->name('cms_funnels'); $offers = $this->name('cms_download_offers');
        foreach ($this->connection->fetchAllAssociative("SELECT f.offerId, f.loose, o.title FROM {$table} f INNER JOIN {$offers} o ON o.id = f.offerId") as $row) {
            $loose = json_decode((string) $row['loose'], true);
            $mails = $this->convert($loose['mails'] ?? [], $row['title'], 'Entwurf');
            if ($mails === null) continue;
            $this->connection->update($table, ['loose' => json_encode([...$loose, 'mails' => $mails], JSON_THROW_ON_ERROR)], ['offerId' => $row['offerId']]);
        }
    }

    /** @return list<array{day: int, email: string}>|null references instead of texts, or null when nothing is left to move. */
    private function convert(array $mails, string $title, string $kind): ?array
    {
        if ($mails === [] || array_filter($mails, static fn (array $mail) => !isset($mail['email'])) === []) return null;
        $converted = [];
        foreach ($mails as $index => $mail) {
            if (isset($mail['email'])) { $converted[] = $mail; continue; }
            [$subject, $body] = [(string) ($mail['subject'] ?? ''), (string) ($mail['body'] ?? '')];
            if ($subject === '' && $body === '') continue;
            $id = bin2hex(random_bytes(16));
            $this->connection->insert($this->name('cms_emails'), ['id' => $id, 'name' => mb_substr($title . ': ' . ($subject ?: $kind . ' ' . ($index + 1)), 0, 120),
                'subject' => $subject, 'body' => $body, 'updatedAt' => gmdate('Y-m-d H:i:s')]);
            $converted[] = ['day' => (int) ($mail['day'] ?? 0), 'email' => $id];
        }
        return $converted;
    }

    private function restore(string $name, string $key, string $column): void
    {
        $table = $this->name($name); $emails = $this->name('cms_emails');
        foreach ($this->connection->fetchAllAssociative("SELECT {$key} AS k, {$column} AS v FROM {$table} WHERE {$column} IS NOT NULL") as $row) {
            $value = json_decode((string) $row['v'], true);
            if (($value['mails'] ?? []) === []) continue;
            foreach ($value['mails'] as &$mail) {
                if (!isset($mail['email'])) continue;
                $text = $this->connection->fetchAssociative("SELECT subject, body FROM {$emails} WHERE id = ?", [$mail['email']]);
                $mail = ['day' => $mail['day'], 'subject' => $text['subject'] ?? '', 'body' => $text['body'] ?? ''];
            }
            unset($mail);
            $this->connection->update($table, [$column => json_encode($value, JSON_THROW_ON_ERROR)], [$key => $row['k']]);
        }
    }
}
