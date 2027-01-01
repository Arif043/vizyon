<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Application funnels: their step on the offer, the applications and their counters. */
final class Version20270103090000 extends PrefixMigration
{
    private const COLUMNS = [
        'cms_download_offers' => ['application' => ['json', ['notnull' => false]]],
        'cms_download_leads' => ['appliedAt' => ['datetime_immutable', ['notnull' => false]]],
        'cms_download_funnel_days' => ['applicationViews' => ['integer', ['default' => 0]], 'applications' => ['integer', ['default' => 0]],
            'qualified' => ['integer', ['default' => 0]], 'prepareViews' => ['integer', ['default' => 0]]],
    ];

    /** Describes the change. */
    public function getDescription(): string { return 'Add application funnels.'; }

    /** Adds the columns and the table of applications, resumably. */
    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            if (!$schema->hasTable($this->name($name))) continue;
            $table = $schema->getTable($this->name($name));
            foreach ($columns as $column => [$type, $options]) if (!$table->hasColumn($column)) $table->addColumn($column, $type, $options);
        }
        if (!$schema->hasTable($this->name('cms_applications'))) $this->applications($schema);
    }

    /** Drops the table and the columns. */
    public function down(Schema $schema): void
    {
        if ($schema->hasTable($this->name('cms_applications'))) $schema->dropTable($this->name('cms_applications'));
        foreach (self::COLUMNS as $name => $columns) {
            if (!$schema->hasTable($this->name($name))) continue;
            $table = $schema->getTable($this->name($name));
            foreach (array_keys($columns) as $column) if ($table->hasColumn($column)) $table->dropColumn($column);
        }
    }

    private function applications(Schema $schema): void
    {
        $table = $schema->createTable($this->name('cms_applications'));
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        foreach (['offerId' => 32, 'offerTitle' => 120, 'locale' => 12, 'email' => 254, 'name' => 100] as $column => $length) $table->addColumn($column, 'string', ['length' => $length]);
        foreach (['phone' => 40, 'originKey' => 32, 'hook' => 8] as $column => $length) $table->addColumn($column, 'string', ['length' => $length, 'default' => '']);
        $table->addColumn('answers', 'json');
        $table->addColumn('fit', 'boolean');
        $table->addColumn('consentText', 'text');
        $table->addColumn('status', 'string', ['length' => 12, 'default' => 'new']);
        $table->addColumn('value', 'integer', ['notnull' => false]);
        $table->addColumn('requestId', 'string', ['length' => 32, 'notnull' => false]);
        $table->addColumn('createdAt', 'datetime_immutable');
        foreach (['bookedAt', 'wonAt'] as $column) $table->addColumn($column, 'datetime_immutable', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['offerId', 'createdAt'], $this->name('cms_application_offer'));
        $table->addIndex(['email'], $this->name('cms_application_email'));
        $table->addUniqueIndex(['requestId'], $this->name('cms_application_request'));
    }
}
