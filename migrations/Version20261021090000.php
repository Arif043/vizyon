<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vizyon\Feature\Blog\Model\PostSlug;
use Vizyon\Feature\Blog\Service\BlogPaths;
use Vizyon\Feature\Content\Service\ContentCatalog;

/** Adds current post URLs and permanent per-topic URL reservations. */
final class Version20261021090000 extends AbstractMigration
{
    /** Describes the additive routing migration. */
    public function getDescription(): string { return 'Add title-derived blog URLs and redirect history; backfill published snapshots only.'; }
    /** MariaDB schema changes commit implicitly. */
    public function isTransactional(): bool { return false; }
    /** Preserves FK collations and tolerates partially completed DDL. */
    public function up(Schema $schema): void
    {
        $posts = $schema->getTable('cms_blog_posts');
        if (!$posts->hasColumn('publishedSlug')) $posts->addColumn('publishedSlug', 'string', ['length' => 160, 'notnull' => false]);
        if (!$posts->hasIndex('cms_blog_posts_slug')) $posts->addUniqueIndex(['pageKey', 'locale', 'publishedSlug'], 'cms_blog_posts_slug');
        $paths = $schema->hasTable('cms_blog_post_paths') ? $schema->getTable('cms_blog_post_paths') : $schema->createTable('cms_blog_post_paths');
        foreach (['pageKey' => 80, 'locale' => 12, 'slug' => 160, 'post_id' => 32] as $name => $length) {
            if (!$paths->hasColumn($name)) $paths->addColumn($name, 'string', ['length' => $length]);
            if ($name === 'post_id') $paths->getColumn($name)->setPlatformOptions($posts->getColumn('id')->getPlatformOptions());
        }
        if ($paths->getPrimaryKey() === null) $paths->setPrimaryKey(['pageKey', 'locale', 'slug']);
        if (!$paths->getForeignKeys()) $paths->addForeignKeyConstraint('cms_blog_posts', ['post_id'], ['id'], ['onDelete' => 'CASCADE']);
    }
    /** Uses DBAL for migration-only data backfill, without publishing or modifying draft text. */
    public function postUp(Schema $schema): void
    {
        $pages = (new ContentCatalog(getcwd() . '/config/cms.json'))->read()['pages'];
        $website = getcwd() . '/config/website.php';
        if (is_file($website)) $pages = array_replace($pages, require $website);
        $rows = $this->connection->createQueryBuilder()->select('id', 'pageKey', 'locale', 'publication', 'publishedSlug')->from('cms_blog_posts')
            ->where('publication IS NOT NULL AND publishedAt IS NOT NULL')->orderBy('createdAt')->addOrderBy('id')->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) $this->backfill($row, $pages);
    }
    private function backfill(array $row, array $pages): void
    {
        $publication = json_decode($row['publication'], true, 64, JSON_THROW_ON_ERROR);
        $base = PostSlug::fromTitle($publication['title']);
        for ($number = 1; $number <= 10000; $number++) {
            $slug = $number === 1 && $row['publishedSlug'] !== null ? $row['publishedSlug'] : PostSlug::candidate($base, $number);
            if (BlogPaths::blocked($pages, $row['pageKey'], $row['locale'], $slug)) continue;
            $owner = $this->connection->createQueryBuilder()->select('post_id')->from('cms_blog_post_paths')
                ->where('pageKey = :page AND locale = :locale AND slug = :slug')
                ->setParameter('page', $row['pageKey'])->setParameter('locale', $row['locale'])->setParameter('slug', $slug)->executeQuery()->fetchOne();
            if ($owner !== false && $owner !== $row['id']) continue;
            if ($owner === false) $this->connection->insert('cms_blog_post_paths', ['pageKey' => $row['pageKey'], 'locale' => $row['locale'], 'slug' => $slug, 'post_id' => $row['id']]);
            $this->connection->update('cms_blog_posts', ['publishedSlug' => $slug], ['id' => $row['id']]);
            return;
        }
        throw new \RuntimeException('Unable to allocate a blog URL during migration.');
    }
    /** Explicit rollback retains editable and published content, removing only derived URLs. */
    public function down(Schema $schema): void
    {
        $schema->dropTable('cms_blog_post_paths');
        $schema->getTable('cms_blog_posts')->dropIndex('cms_blog_posts_slug');
        $schema->getTable('cms_blog_posts')->dropColumn('publishedSlug');
    }
}
