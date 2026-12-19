<?php

namespace ControleOnline\Queue\Tests\Service;

use ControleOnline\Service\DisplayRoutingRules;
use PHPUnit\Framework\TestCase;

/**
 * Warehouse x display x integration matrix (api-platform-queue#24).
 */
class DisplayRoutingRulesTest extends TestCase
{
    private const FULL = ['id' => 10, 'type' => 'fulfillment', 'name' => 'Mercado Livre Full'];
    private const OWN = ['id' => 11, 'type' => 'own', 'name' => 'Depósito Jagunços'];

    public function testDefaultWithoutRowsKeepsFullOutAndOthersIn(): void
    {
        self::assertFalse(DisplayRoutingRules::isEnabled([], null, self::FULL, 'MercadoLivre'));
        self::assertTrue(DisplayRoutingRules::isEnabled([], null, self::OWN, 'MercadoLivre'));
        self::assertTrue(DisplayRoutingRules::isEnabled([], 7, self::OWN, 'Amazon'));
        self::assertTrue(DisplayRoutingRules::isEnabled([], null, null, 'Amazon'));
    }

    public function testSeededCompanyRowsMatchTheDefault(): void
    {
        $rows = [
            ['display_id' => null, 'inventory_id' => 10, 'integration_key' => '', 'enabled' => false],
            ['display_id' => null, 'inventory_id' => 11, 'integration_key' => '', 'enabled' => true],
        ];

        self::assertFalse(DisplayRoutingRules::isEnabled($rows, 7, self::FULL, 'mercadolivre'));
        self::assertTrue(DisplayRoutingRules::isEnabled($rows, 7, self::OWN, 'mercadolivre'));
    }

    public function testDisplayOnlyMercadoLivreExcludesAmazonButKeepsFullOut(): void
    {
        $rows = [
            ['display_id' => null, 'inventory_id' => 10, 'integration_key' => '', 'enabled' => false],
            ['display_id' => 7, 'inventory_id' => null, 'integration_key' => 'mercadolivre', 'enabled' => true],
            ['display_id' => 7, 'inventory_id' => null, 'integration_key' => '', 'enabled' => false],
        ];

        self::assertTrue(DisplayRoutingRules::isEnabled($rows, 7, self::OWN, 'MercadoLivre'));
        self::assertFalse(DisplayRoutingRules::isEnabled($rows, 7, self::OWN, 'Amazon'));
        self::assertFalse(DisplayRoutingRules::isEnabled($rows, 7, self::FULL, 'MercadoLivre'));
        // Another display is untouched by display 7's channel gate.
        self::assertTrue(DisplayRoutingRules::isEnabled($rows, 8, self::OWN, 'Amazon'));
    }

    public function testDisplayCanEnableTheFullWarehouse(): void
    {
        $rows = [
            ['display_id' => null, 'inventory_id' => 10, 'integration_key' => '', 'enabled' => false],
            ['display_id' => 7, 'inventory_id' => 10, 'integration_key' => '', 'enabled' => true],
        ];

        self::assertTrue(DisplayRoutingRules::isEnabled($rows, 7, self::FULL, 'mercadolivre'));
        self::assertFalse(DisplayRoutingRules::isEnabled($rows, 8, self::FULL, 'mercadolivre'));
    }

    public function testExactCellBeatsBothGates(): void
    {
        $rows = [
            ['display_id' => null, 'inventory_id' => 10, 'integration_key' => '', 'enabled' => false],
            ['display_id' => 7, 'inventory_id' => null, 'integration_key' => '', 'enabled' => false],
            ['display_id' => 7, 'inventory_id' => 10, 'integration_key' => 'amazon', 'enabled' => true],
        ];

        self::assertTrue(DisplayRoutingRules::isEnabled($rows, 7, self::FULL, 'Amazon'));
        self::assertFalse(DisplayRoutingRules::isEnabled($rows, 7, self::FULL, 'MercadoLivre'));
    }

    public function testGatesForTheConfigurationScreen(): void
    {
        $rows = [
            ['display_id' => 7, 'inventory_id' => null, 'integration_key' => 'mercadolivre', 'enabled' => true],
            ['display_id' => 7, 'inventory_id' => null, 'integration_key' => '', 'enabled' => false],
        ];

        self::assertTrue(DisplayRoutingRules::channelEnabled($rows, 7, 'MercadoLivre'));
        self::assertFalse(DisplayRoutingRules::channelEnabled($rows, 7, 'Amazon'));
        // Warehouse checkbox is not polluted by the channel gate.
        self::assertTrue(DisplayRoutingRules::warehouseEnabled($rows, 7, self::OWN));
        self::assertFalse(DisplayRoutingRules::warehouseEnabled($rows, 7, self::FULL));
    }

    public function testIntegrationKeyNormalization(): void
    {
        self::assertSame('mercadolivre', DisplayRoutingRules::normalizeIntegrationKey('MercadoLivre'));
        self::assertSame('mercadolivre', DisplayRoutingRules::normalizeIntegrationKey('mercado-livre'));
        self::assertSame('food99', DisplayRoutingRules::normalizeIntegrationKey('99 Food'));
        self::assertSame('', DisplayRoutingRules::normalizeIntegrationKey(null));
    }
}
