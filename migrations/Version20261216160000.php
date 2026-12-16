<?php

declare(strict_types=1);

namespace DoctrineMigrations\Queue;

use ControleOnline\Migration\TenantAwareMigration;
use Doctrine\DBAL\Schema\Schema;

/**
 * Adds the `picking` display type (ControleOnline/api-platform-queue#18). Tenants whose
 * display_type is still the baseline enum get the new value; varchar columns need nothing.
 */
final class Version20261216160000 extends TenantAwareMigration
{
    public function getDescription(): string
    {
        return 'Allow the picking display type.';
    }

    public function up(Schema $schema): void
    {
        $columnType = (string) $this->connection->fetchOne(
            'SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
            ['display', 'display_type']
        );
        if (!str_starts_with(strtolower($columnType), 'enum(') || str_contains($columnType, "'picking'")) {
            return;
        }

        $this->addSql("ALTER TABLE `display` MODIFY `display_type` ENUM('production','conference','tracking','picking') NOT NULL DEFAULT 'production'");
    }

    public function down(Schema $schema): void
    {
        return;
    }
}
