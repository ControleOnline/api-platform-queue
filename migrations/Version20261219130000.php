<?php

declare(strict_types=1);

namespace DoctrineMigrations\Queue;

use ControleOnline\Migration\TenantAwareMigration;
use Doctrine\DBAL\Schema\Schema;

/**
 * Repairs the display routing matrix seed (api-platform-queue#24): tenants
 * with an orphan warehouse (inventory.people_id without a people row) failed
 * Version20261219120000 on the company foreign key, leaving the table created
 * but unseeded. Seeds only warehouses whose company exists and only cells
 * that are still missing, so it is idempotent everywhere.
 */
final class Version20261219130000 extends TenantAwareMigration
{
    public function getDescription(): string
    {
        return 'Seed display routing matrix skipping orphan warehouses.';
    }

    public function up(Schema $schema): void
    {
        $tableExists = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            ['display_inventory_integration']
        );
        if ($tableExists === 0) {
            return;
        }

        $inventoryExists = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            ['inventory']
        );
        if ($inventoryExists === 0) {
            return;
        }

        $this->addSql(<<<'SQL'
            INSERT INTO display_inventory_integration (company_id, display_id, inventory_id, integration_key, enabled)
            SELECT i.people_id, NULL, i.id, '',
                   CASE WHEN LOWER(TRIM(i.type)) = 'fulfillment'
                          OR i.inventory REGEXP '(^|[^a-zA-Z])full([^a-zA-Z]|$)'
                        THEN 0 ELSE 1 END
              FROM inventory i
              JOIN people p ON p.id = i.people_id
             WHERE NOT EXISTS (
                       SELECT 1 FROM display_inventory_integration d
                        WHERE d.company_id = i.people_id
                          AND d.display_id IS NULL
                          AND d.inventory_id = i.id
                          AND d.integration_key = ''
                   )
            SQL);
    }

    public function down(Schema $schema): void
    {
        return;
    }
}
