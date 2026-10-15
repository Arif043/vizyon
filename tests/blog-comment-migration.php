<?php

declare(strict_types=1);

use App\Migrations\Version20261022090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $posts = $schema->createTable('cms_blog_posts');
$posts->addColumn('id', 'string', ['length' => 32, 'platformOptions' => ['collation' => 'utf8mb4_unicode_ci']]); $posts->setPrimaryKey(['id']);
$migration = new Version20261022090000($connection, new NullLogger()); $migration->up($schema);
$table = $schema->getTable('cms_blog_comments');
authCheck($table->getColumn('version')->getDefault() === 1, 'Migrated comment inserts need the ORM version default.');
authCheck($table->getColumn('post_id')->getCollation() === 'utf8mb4_unicode_ci', 'Comment foreign keys must inherit post-ID collations.');
authCheck($table->hasIndex('cms_comments_public') && $table->hasIndex('cms_comments_request'), 'Visibility reads and retry identities require indexes.');
authCheck(current($table->getForeignKeys())->getOption('onDelete') === 'CASCADE', 'Deleting a post removes its comments.');
$previous = clone $schema; $migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Comment migration must support partial-DDL restarts.');
$migration->down($schema); authCheck($schema->hasTable('cms_blog_posts') && !$schema->hasTable('cms_blog_comments'), 'Rollback must not delete blog posts.');
$policy = new \App\Migrations\Version20261023090000($connection, new NullLogger()); $policy->up($schema);
authCheck($schema->getTable('cms_blog_posts')->getColumn('commentMode')->getDefault() === 'moderated', 'Existing posts must retain moderated comments after migration.');
$previous = clone $schema; $policy->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Policy migration must support restarting partial DDL.');
$policy->down($schema); authCheck(!$schema->getTable('cms_blog_posts')->hasColumn('commentMode'), 'Policy rollback must not remove posts.');
$connection->close(); echo "Comment migration: version default, FK collation, indexes, deletion and restarts passed.\n";
