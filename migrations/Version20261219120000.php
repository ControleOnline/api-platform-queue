<?php

declare(strict_types=1);

namespace DoctrineMigrations\Queue;

use ControleOnline\Migration\TenantAwareMigration;
use Doctrine\DBAL\Schema\Schema;

/**
 * Warehouse x display x integration matrix (api-platform-queue#24): whether a
 * warehouse/channel goes to a display's picking/conference. Seeded idempotently (only warehouses whose company still exists in people: orphan inventory rows in some
 * tenants violated fk_dii_company and failed the 2026-12-19 production deploy; tenants where the table was
 * created but the seed failed are repaired on re-run) from the
 * existing warehouses so the configuration is visible and editable with the
 * exact behaviour shipped in api-platform-integration#381: fulfillment/Full
 * warehouse out (enabled=0), every other warehouse in (enabled=1), company
 * rule (display_id NULL), every channel (integration_key '').
 */
final class Version20261219120000 extends TenantAwareMigration
{
    public function getDescription(): string
    {
        return 'Display routing matrix (warehouse x display x integration), seeded Full out / others in.';
    }

    public function up(Schema $schema): void
    {
        $exists = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            ['display_inventory_integration']
        );
        if ($exists === 0) {
            $this->addSql(<<<'SQL'
            CREATE TABLE display_inventory_integration (
                id INT AUTO_INCREMENT NOT NULL,
                company_id INT NOT NULL,
                display_id INT DEFAULT NULL,
                inventory_id INT DEFAULT NULL,
                integration_key VARCHAR(50) NOT NULL DEFAULT '',
                enabled TINYINT(1) NOT NULL DEFAULT 1,
                INDEX idx_dii_company_display (company_id, display_id),
                INDEX idx_dii_inventory (inventory_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
            $this->addSql('ALTER TABLE display_inventory_integration ADD CONSTRAINT fk_dii_company FOREIGN KEY (company_id) REFERENCES people (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE display_inventory_integration ADD CONSTRAINT fk_dii_display FOREIGN KEY (display_id) REFERENCES display (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE display_inventory_integration ADD CONSTRAINT fk_dii_inventory FOREIGN KEY (inventory_id) REFERENCES inventory (id) ON DELETE CASCADE');
        }

        // Seed only when the warehouse table is there (fresh tenants may not
        // have it yet; the resolver default covers them).
        $inventoryExists = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (?, ?)',
            ['inventory', 'people']
        );
        if ($inventoryExists === 2) {
            $this->addSql(<<<'SQL'
                INSERT INTO display_inventory_integration (company_id, display_id, inventory_id, integration_key, enabled)
                SELECT inventory.people_id, NULL, inventory.id, '',
                       CASE WHEN LOWER(TRIM(inventory.type)) = 'fulfillment'
                              OR inventory.inventory REGEXP '(^|[^a-zA-Z])full([^a-zA-Z]|$)'
                            THEN 0 ELSE 1 END
                  FROM inventory
                  JOIN people ON people.id = inventory.people_id
                 WHERE NOT EXISTS (
                       SELECT 1 FROM display_inventory_integration existing
                        WHERE existing.inventory_id = inventory.id
                          AND existing.display_id IS NULL
                          AND existing.integration_key = ''
                 )
                SQL);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS display_inventory_integration');
    }
}
