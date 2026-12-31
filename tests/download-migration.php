<?php

declare(strict_types=1);

use App\Migrations\{Version20261211090000, Version20261212090000, Version20261213090000, Version20261214090000, Version20261215090000, Version20261217090000, Version20261228090000, Version20261230090000, Version20261231100000};
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Vizyon\Feature\Download\Model\{DownloadFunnelDay, DownloadLead, DownloadOffer};
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Shared\Persistence\EntityManagerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema();
$migration = new Version20261211090000($connection, new NullLogger()); $migration->up($schema);
$reach = new Version20261212090000($connection, new NullLogger()); $reach->up($schema);
$tags = new Version20261213090000($connection, new NullLogger()); $tags->up($schema);
$preview = new Version20261214090000($connection, new NullLogger()); $preview->up($schema);
$button = new Version20261215090000($connection, new NullLogger()); $button->up($schema);
$page = new Version20261217090000($connection, new NullLogger()); $page->up($schema);
$funnel = new Version20261228090000($connection, new NullLogger()); $funnel->up($schema);
$diagram = new Version20261230090000($connection, new NullLogger()); $diagram->up($schema);
$links = new Version20261231100000($connection, new NullLogger()); $links->up($schema);
$leads = $schema->getTable('cms_download_leads');
authCheck(count($leads->getForeignKeys()) === 1 && $leads->getIndex('cms_download_lead_token')->isUnique(), 'Contacts reference offers and tokens are unique.');
$before = clone $schema; $migration->up($schema); $reach->up($schema); $tags->up($schema); $preview->up($schema); $button->up($schema); $page->up($schema); $funnel->up($schema); $diagram->up($schema); $links->up($schema);
$comparator = $connection->createSchemaManager()->createComparator();
authCheck($comparator->compareSchemas($before, $schema)->isEmpty(), 'The download migration must resume safely.');
$manager = EntityManagerFactory::create(['database_url' => 'sqlite:///:memory:', 'table_prefix' => '']);
$entity = (new SchemaTool($manager))->getSchemaFromMetadata([$manager->getClassMetadata(DownloadOffer::class), $manager->getClassMetadata(DownloadLead::class), $manager->getClassMetadata(DownloadFunnelDay::class), $manager->getClassMetadata(Funnel::class)]);
$diff = $comparator->compareSchemas($schema, $entity);
authCheck($diff->getAlteredTables() === [] && $diff->getCreatedTables() === [], 'The migration must match the download mapping.');
$offers = $schema->getTable('cms_download_offers');
authCheck(count($offers->getForeignKeys()) === 1 && $offers->hasIndex('cms_download_offer_preview') && $offers->hasIndex('cms_download_offer_page'), 'Offers reference their preview image and find their page.');
authCheck($schema->getTable('cms_download_funnel_days')->getIndex('cms_download_funnel_day')->isUnique() && $leads->getIndex('cms_download_lead_unsubscribe')->isUnique() && $leads->hasIndex('cms_download_lead_series'), 'Funnel counters are unique per offer, day and variant; contacts find their series and unsubscribe link.');
authCheck($schema->getTable('cms_download_funnel_days')->getIndex('cms_download_funnel_day')->getColumns() === ['offerId', 'day', 'variant', 'origin'] && $schema->getTable('cms_funnels')->getPrimaryKey()->getColumns() === ['offerId'] && $leads->hasColumn('originKey'), 'Counters are unique per source too; every funnel keeps one diagram.');
$links->down($schema); authCheck(!$schema->hasTable('cms_funnel_link_days') && !$schema->hasTable('cms_newsletter_reports') && !$schema->getTable('cms_funnels')->hasColumn('links'), 'Rollback must drop links, clicks and reports.');
$diagram->down($schema); authCheck(!$schema->hasTable('cms_funnels') && !$schema->getTable('cms_download_leads')->hasColumn('originKey') && $schema->getTable('cms_download_funnel_days')->getIndex('cms_download_funnel_day')->getColumns() === ['offerId', 'day', 'variant'], 'Rollback must drop the diagrams and the sources.');
$funnel->down($schema); authCheck(!$schema->hasTable('cms_download_funnel_days') && !$schema->getTable('cms_download_leads')->hasColumn('seriesNextAt') && !$schema->getTable('cms_download_leads')->hasColumn('source') && !$schema->getTable('cms_download_offers')->hasColumn('nextStep') && !$schema->getTable('cms_download_offers')->hasColumn('series'), 'Rollback must drop the funnel.');
$page->down($schema); authCheck(!$schema->getTable('cms_download_offers')->hasColumn('pagePath') && !$schema->getTable('cms_download_offers')->hasColumn('page') && !$schema->getTable('cms_download_offers')->hasIndex('cms_download_offer_page'), 'Rollback must drop the own page.');
$button->down($schema); authCheck(!$schema->getTable('cms_download_offers')->hasColumn('signUpByButton'), 'Rollback must drop the sign-up by button.');
$preview->down($schema); authCheck(!$schema->getTable('cms_download_offers')->hasColumn('preview_id') && $schema->getTable('cms_download_offers')->getForeignKeys() === [], 'Rollback must drop the preview.');
$tags->down($schema); authCheck(!$schema->getTable('cms_download_offers')->hasColumn('reachTags'), 'Rollback must drop the Reach tags.');
$reach->down($schema); authCheck(!$schema->getTable('cms_download_leads')->hasColumn('reachSyncedAt') && !$schema->getTable('cms_download_offers')->hasColumn('newsletterExchange'), 'Rollback must drop the exchange and Reach columns.');
$migration->down($schema); authCheck(!$schema->hasTable('cms_download_leads') && !$schema->hasTable('cms_download_offers'), 'Rollback must drop both tables.');
echo "Download migration: relations, exchange, Reach, tag, preview, sign-up-by-button, page, funnel and diagram columns, restart safety, mapping match and rollback passed.\n";
