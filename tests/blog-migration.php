<?php

declare(strict_types=1);

use App\Migrations\Version20261016090000;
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
$connection->close();
echo "Blog migration column sizes, scoped index, automatic SQL and restart checks passed.\n";
