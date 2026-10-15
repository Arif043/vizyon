<?php

declare(strict_types=1);

use App\Migrations\Version20261016090000;
use App\Migrations\Version20261017090000;
use App\Migrations\Version20261018090000;
use App\Migrations\Version20261019090000;
use App\Migrations\Version20261020090000;
use App\Migrations\Version20261021090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema();
$migration = new Version20261016090000($connection, new NullLogger());
$migration->up($schema);
authCheck($migration->getSql() === [], 'Blog migration must only use automatic schema-diff SQL.');
$table = $schema->getTable('cms_blog_posts');
authCheck($table->getColumn('body')->getLength() === 16777215, 'Unicode blog drafts must not be truncated by a small MySQL TEXT column.');
authCheck($table->hasIndex('cms_blog_posts_scope'), 'Topic/locale queries require a scope index.');
$previous = clone $schema;
$migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Blog migration must tolerate re-running after table creation.');
$migration->down($schema);
authCheck(!$schema->hasTable('cms_blog_posts'), 'Explicit rollback only removes blog storage.');
$migration->up($schema);
$richText = new Version20261017090000($connection, new NullLogger());
$richText->up($schema);
authCheck(!$schema->getTable('cms_blog_posts')->getColumn('bodyDelta')->getNotnull(), 'Legacy posts must keep a nullable formatting document.');
$previous = clone $schema; $richText->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Rich-text migration must tolerate restarts.');
$richText->down($schema);
authCheck($schema->getTable('cms_blog_posts')->hasColumn('body') && !$schema->getTable('cms_blog_posts')->hasColumn('bodyDelta'), 'Formatting rollback must preserve plain text.');
$media = $schema->createTable('cms_media');
$media->addColumn('id', 'string', ['length' => 32, 'platformOptions' => ['collation' => 'utf8mb4_unicode_ci']]); $media->setPrimaryKey(['id']);
$fields = new Version20261018090000($connection, new NullLogger()); $fields->up($schema);
authCheck(!$schema->getTable('cms_blog_posts')->getColumn('elements')->getNotnull(), 'Legacy metadata must remain distinguishable from saved custom fields.');
authCheck($schema->getTable('cms_blog_post_media')->getColumn('media_id')->getCollation() === 'utf8mb4_unicode_ci', 'Blog media FKs must inherit source collations.');
$previous = clone $schema; $fields->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Post field migration must tolerate partial DDL restarts.');
$fields->down($schema);
$repair = new Version20261019090000($connection, new NullLogger()); $repair->up($schema);
authCheck($schema->getTable('cms_blog_posts')->getColumn('version')->getDefault() === 1, 'Doctrine omits version on INSERT; migrated MariaDB tables require DEFAULT 1.');
$publication = new Version20261020090000($connection, new NullLogger()); $publication->up($schema);
authCheck(!$schema->getTable('cms_blog_posts')->getColumn('publication')->getNotnull()
    && !$schema->getTable('cms_blog_posts')->getColumn('publishedAt')->getNotnull(), 'Existing posts must not be automatically published.');
$previous = clone $schema; $publication->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Publication migration must tolerate partial DDL restarts.');
$publication->down($schema);
authCheck($schema->getTable('cms_blog_posts')->hasColumn('body') && !$schema->getTable('cms_blog_posts')->hasColumn('publication'), 'Publication rollback preserves drafts.');
authCheck($schema->getTable('cms_blog_posts')->hasColumn('title') && $schema->getTable('cms_blog_posts')->hasColumn('body'), 'Custom field rollback must preserve old metadata and editor content.');
$publication->up($schema);
$paths = new Version20261021090000($connection, new NullLogger()); $paths->up($schema);
authCheck(!$schema->getTable('cms_blog_posts')->getColumn('publishedSlug')->getNotnull()
    && $schema->getTable('cms_blog_post_paths')->getPrimaryKey()->getColumns() === ['pageKey', 'locale', 'slug'], 'Post routing needs nullable draft slugs and unique scoped reservations.');
$previous = clone $schema; $paths->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Post URL DDL must tolerate partial restarts.');
$physical = clone $schema;
foreach ($physical->getTables() as $physicalTable) foreach ($physicalTable->getColumns() as $column) $column->setPlatformOptions([]);
foreach ($physical->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
foreach ([1, 2, 3] as $number) {
    $connection->insert('cms_blog_posts', ['id' => str_repeat((string) $number, 32), 'pageKey' => 'journal', 'topic' => 'garden', 'locale' => 'de-DE',
        'title' => 'Newer private title', 'excerpt' => '', 'body' => 'Private body', 'createdAt' => '2026-01-01 00:00:00', 'updatedAt' => '2026-01-01 00:00:00',
        'version' => 1, 'publication' => $number === 3 ? null : json_encode(['title' => 'Gärten']), 'publishedAt' => $number === 3 ? null : '2026-01-01 00:00:00']);
}
$paths->postUp($schema); $paths->postUp($schema);
$rows = $connection->createQueryBuilder()->select('publishedSlug')->from('cms_blog_posts')->orderBy('id')->executeQuery()->fetchFirstColumn();
authCheck($rows === ['gaerten', 'gaerten-2', null], 'Backfill derives unique URLs from published titles, never newer private titles or drafts.');
authCheck((int) $connection->createQueryBuilder()->select('COUNT(*)')->from('cms_blog_post_paths')->executeQuery()->fetchOne() === 2, 'Restarted URL backfill cannot duplicate reservations.');
$paths->down($schema);
authCheck($schema->getTable('cms_blog_posts')->hasColumn('publication') && !$schema->hasTable('cms_blog_post_paths'), 'URL rollback preserves published content.');
$connection->close();
echo "Blog migration column sizes, scoped index, automatic SQL and restart checks passed.\n";
