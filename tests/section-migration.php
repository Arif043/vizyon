<?php

declare(strict_types=1);

use App\Migrations\Version20261015090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$schema = new Schema();
foreach (['cms_page_drafts' => 96, 'cms_media' => 32] as $name => $length) {
    $table = $schema->createTable($name);
    $table->addColumn('id', 'string', ['length' => $length, 'platformOptions' => ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci']]);
    $table->setPrimaryKey(['id']);
}
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$migration = new Version20261015090000($connection, new NullLogger());
$migration->up($schema);
authCheck($migration->getSql() === [], 'Migration must not queue SQL in addition to automatic schema diff SQL.');
authCheck($schema->getTable('cms_page_drafts')->hasColumn('sections'), 'Migration must add nullable section JSON.');
$join = $schema->getTable('cms_page_draft_media');
authCheck(count($join->getForeignKeys()) === 2, 'Both media reference foreign keys must exist.');
authCheck($join->getColumn('media_id')->getCollation() === 'utf8mb4_unicode_ci', 'FK columns must inherit referenced string collation, not database defaults.');
$before = clone $schema; $migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($before, $schema)->isEmpty(), 'Re-running after partial DDL must not duplicate columns, keys or constraints.');
$connection->close();
echo "Section migration collation, automatic SQL and restart safety checks passed.\n";
