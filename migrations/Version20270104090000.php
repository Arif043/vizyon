<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Sales funnels: their settings on the offer, products, orders and counters. */
final class Version20270104090000 extends PrefixMigration
{
    private const COUNTERS = ['orderViews', 'orders', 'sales', 'bumps', 'upsellViews', 'upsells', 'downsellViews', 'downsells'];

    /** Describes the change. */
    public function getDescription(): string { return 'Add sales funnels with products and orders.'; }

    /** Adds the columns and tables, resumably. */
    public function up(Schema $schema): void
    {
        foreach ($this->columns() as $name => $columns) {
            if (!$schema->hasTable($this->name($name))) continue;
            $table = $schema->getTable($this->name($name));
            foreach ($columns as $column => [$type, $options]) if (!$table->hasColumn($column)) $table->addColumn($column, $type, $options);
        }
        if (!$schema->hasTable($this->name('cms_products'))) $this->products($schema);
        if (!$schema->hasTable($this->name('cms_orders'))) $this->orders($schema);
    }

    /** Drops the tables and columns. */
    public function down(Schema $schema): void
    {
        foreach (['cms_products', 'cms_orders'] as $table) if ($schema->hasTable($this->name($table))) $schema->dropTable($this->name($table));
        foreach ($this->columns() as $name => $columns) {
            if (!$schema->hasTable($this->name($name))) continue;
            $table = $schema->getTable($this->name($name));
            foreach (array_keys($columns) as $column) if ($table->hasColumn($column)) $table->dropColumn($column);
        }
    }

    private function columns(): array
    {
        return ['cms_download_offers' => ['sale' => ['json', ['notnull' => false]]],
            'cms_download_leads' => ['purchasedAt' => ['datetime_immutable', ['notnull' => false]]],
            'cms_download_funnel_days' => array_fill_keys(self::COUNTERS, ['integer', ['default' => 0]])];
    }

    private function products(Schema $schema): void
    {
        $table = $schema->createTable($this->name('cms_products'));
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('name', 'string', ['length' => 120]);
        $table->addColumn('description', 'text');
        $table->addColumn('cents', 'integer');
        $table->addColumn('currency', 'string', ['length' => 3]);
        $table->addColumn('taxNote', 'string', ['length' => 160]);
        $table->addColumn('fileOffer', 'string', ['length' => 32, 'default' => '']);
        $table->setPrimaryKey(['id']);
    }

    private function orders(Schema $schema): void
    {
        $table = $schema->createTable($this->name('cms_orders'));
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        foreach (['offerId' => 32, 'offerTitle' => 120, 'locale' => 12, 'email' => 254, 'name' => 100, 'kind' => 8, 'currency' => 3, 'seed' => 32] as $column => $length) {
            $table->addColumn($column, 'string', ['length' => $length]);
        }
        foreach (['originKey' => 32, 'hook' => 8, 'reference' => 100, 'paymentId' => 100] as $column => $length) $table->addColumn($column, 'string', ['length' => $length, 'default' => '']);
        $table->addColumn('status', 'string', ['length' => 8, 'default' => 'open']);
        $table->addColumn('parentId', 'integer', ['notnull' => false]);
        foreach (['items', 'consent'] as $column) $table->addColumn($column, 'json');
        $table->addColumn('cents', 'integer');
        $table->addColumn('refunded', 'integer', ['default' => 0]);
        foreach (['test', 'upsellDeclined'] as $column) $table->addColumn($column, 'boolean', ['default' => false]);
        $table->addColumn('createdAt', 'datetime_immutable');
        $table->addColumn('paidAt', 'datetime_immutable', ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['offerId', 'createdAt'], $this->name('cms_order_offer'));
        foreach (['reference' => 'cms_order_reference', 'paymentId' => 'cms_order_payment', 'parentId' => 'cms_order_parent'] as $column => $index) $table->addIndex([$column], $this->name($index));
        $table->addUniqueIndex(['seed'], $this->name('cms_order_seed'));
    }
}
