<?php

declare(strict_types=1);

use App\Migrations\Version20261026090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $schema->createTable('cms_media')->addColumn('id', 'string', ['length' => 32, 'platformOptions' => ['collation' => 'utf8mb4_unicode_ci']]);
$migration = new Version20261026090000($connection, new NullLogger()); $migration->up($schema);
$join = $schema->getTable('cms_popup_campaign_media');
authCheck($join->getColumn('media_id')->getCollation() === 'utf8mb4_unicode_ci' && count($join->getForeignKeys()) === 2, 'Popup media relation must preserve collation and references.');
authCheck($schema->getTable('cms_popup_campaigns')->hasIndex('cms_popup_delivery'), 'Window selection must be indexed.');
$before = clone $schema; $migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($before, $schema)->isEmpty(), 'Popup migration must resume safely.');
$migration->down($schema); authCheck($schema->hasTable('cms_media') && !$schema->hasTable('cms_popup_campaigns'), 'Rollback must preserve shared media.');
echo "Popup migration: indexed windows, collation, restart safety and isolated rollback passed.\n";
