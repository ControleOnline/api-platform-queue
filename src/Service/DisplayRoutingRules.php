<?php

namespace ControleOnline\Service;

/**
 * Pure rules of the warehouse x display x integration matrix
 * (api-platform-queue#24, Luiz 19/12/2026 11:55/11:56): whether an item of a
 * given warehouse (depósito) and channel/integration goes to the picking
 * (separação) / conference (conferência) of a given display.
 *
 * A row is one configured cell:
 *   {display_id: ?int, inventory_id: ?int, integration_key: string, enabled: bool}
 * display_id null = company-wide rule (every display); inventory_id null =
 * every warehouse; integration_key '' = every channel.
 *
 * Channel and warehouse are independent gates (both must allow), each gate
 * resolved from the most specific scope that defines it (display before
 * company; the exact channel/warehouse before the "all" row):
 *
 *   enabled = exactCell(display, warehouse, channel)   -- when configured
 *          ?? (channelGate AND warehouseGate)
 *
 * Examples: "display X only Mercado Livre" is (X, null, 'mercadolivre', true)
 * plus (X, null, '', false) and still respects "the Full warehouse never
 * goes" (null, fullId, '', false); "on this display Full does go" is
 * (X, fullId, '', true), which overrides the company warehouse gate.
 *
 * With no rows the warehouse gate defaults to the behaviour shipped in
 * api-platform-integration#381: fulfillment/Full warehouse out, everything
 * else in — so configuring is opt-in per company/display and Jagunços keeps
 * working exactly as before.
 */
final class DisplayRoutingRules
{
    /** Channels the configuration screen offers; any other key still resolves. */
    public const CHANNELS = [
        'mercadolivre' => 'Mercado Livre',
        'amazon' => 'Amazon',
        'shopee' => 'Shopee',
        'ifood' => 'iFood',
        'food99' => 'Food99',
        'pos' => 'PDV',
    ];

    /**
     * Canonical channel key: lower case, no separators, so Order.app
     * ("MercadoLivre"), ProductShowcase.integration_key ("mercado-livre") and
     * the screen label all meet at "mercadolivre". '' means every channel.
     */
    public static function normalizeIntegrationKey(?string $value): string
    {
        $normalized = strtolower(trim((string) $value));
        $normalized = preg_replace('/[^a-z0-9]/', '', $normalized) ?? '';

        return match ($normalized) {
            '99', '99food' => 'food99',
            'pdv' => 'pos',
            default => $normalized,
        };
    }

    /** True for a fulfillment warehouse (Mercado Livre Full and the like). */
    public static function isFulfillmentInventory(?string $type, ?string $name): bool
    {
        if (strtolower(trim((string) $type)) === 'fulfillment') {
            return true;
        }

        return preg_match('/(^|[^a-z])full([^a-z]|$)/i', (string) $name) === 1;
    }

    /**
     * @param list<array{display_id?: ?int, inventory_id?: ?int, integration_key?: ?string, enabled?: bool}> $rows
     * @param ?array{id?: ?int, type?: ?string, name?: ?string} $inventory warehouse of the item, when known
     */
    public static function isEnabled(array $rows, ?int $displayId, ?array $inventory, ?string $channel): bool
    {
        $inventoryId = isset($inventory['id']) && (int) $inventory['id'] > 0 ? (int) $inventory['id'] : null;
        $channelKey = self::normalizeIntegrationKey($channel);

        $exact = self::gate($rows, static fn (array $row): ?int => self::exactScore($row, $displayId, $inventoryId, $channelKey));
        if ($exact !== null) {
            return $exact;
        }

        $channelGate = self::gate($rows, static fn (array $row): ?int => self::channelScore($row, $displayId, $channelKey)) ?? true;
        $warehouseGate = self::gate($rows, static fn (array $row): ?int => self::warehouseScore($row, $displayId, $inventoryId))
            ?? !self::isFulfillmentInventory($inventory['type'] ?? null, $inventory['name'] ?? null);

        return $channelGate && $warehouseGate;
    }

    /** Channel gate alone (configuration screen checkbox). */
    public static function channelEnabled(array $rows, ?int $displayId, ?string $channel): bool
    {
        $channelKey = self::normalizeIntegrationKey($channel);

        return self::gate($rows, static fn (array $row): ?int => self::channelScore($row, $displayId, $channelKey)) ?? true;
    }

    /**
     * Warehouse gate alone (configuration screen checkbox).
     *
     * @param ?array{id?: ?int, type?: ?string, name?: ?string} $inventory
     */
    public static function warehouseEnabled(array $rows, ?int $displayId, ?array $inventory): bool
    {
        $inventoryId = isset($inventory['id']) && (int) $inventory['id'] > 0 ? (int) $inventory['id'] : null;

        return self::gate($rows, static fn (array $row): ?int => self::warehouseScore($row, $displayId, $inventoryId))
            ?? !self::isFulfillmentInventory($inventory['type'] ?? null, $inventory['name'] ?? null);
    }

    /** Enabled of the highest-scored row the scorer accepts, or null. */
    private static function gate(array $rows, callable $score): ?bool
    {
        $bestScore = -1;
        $bestEnabled = null;
        foreach ($rows as $row) {
            $rowScore = $score(self::normalizeRow($row));
            if ($rowScore !== null && $rowScore > $bestScore) {
                $bestScore = $rowScore;
                $bestEnabled = (bool) ($row['enabled'] ?? false);
            }
        }

        return $bestEnabled;
    }

    /** @return array{display_id: ?int, inventory_id: ?int, integration_key: string} */
    private static function normalizeRow(array $row): array
    {
        return [
            'display_id' => isset($row['display_id']) && (int) $row['display_id'] > 0 ? (int) $row['display_id'] : null,
            'inventory_id' => isset($row['inventory_id']) && (int) $row['inventory_id'] > 0 ? (int) $row['inventory_id'] : null,
            'integration_key' => self::normalizeIntegrationKey($row['integration_key'] ?? ''),
        ];
    }

    /** Exact matrix cell: display+warehouse+channel, then company+warehouse+channel. */
    private static function exactScore(array $row, ?int $displayId, ?int $inventoryId, string $channelKey): ?int
    {
        if ($inventoryId === null || $channelKey === '') {
            return null;
        }
        if ($row['inventory_id'] !== $inventoryId || $row['integration_key'] !== $channelKey) {
            return null;
        }
        if ($row['display_id'] !== null && $row['display_id'] !== $displayId) {
            return null;
        }

        return $row['display_id'] !== null ? 1 : 0;
    }

    /** Channel gate rows: every warehouse, this channel or all channels. */
    private static function channelScore(array $row, ?int $displayId, string $channelKey): ?int
    {
        if ($row['inventory_id'] !== null) {
            return null;
        }
        if ($row['integration_key'] !== '' && $row['integration_key'] !== $channelKey) {
            return null;
        }
        if ($row['display_id'] !== null && $row['display_id'] !== $displayId) {
            return null;
        }

        return ($row['display_id'] !== null ? 2 : 0) + ($row['integration_key'] !== '' ? 1 : 0);
    }

    /**
     * Warehouse gate rows: every channel, this warehouse. The
     * (display, every warehouse, every channel) cell belongs to the channel
     * gate ("only Mercado Livre" writes it), never to the warehouse gate.
     */
    private static function warehouseScore(array $row, ?int $displayId, ?int $inventoryId): ?int
    {
        if ($row['integration_key'] !== '' || $inventoryId === null) {
            return null;
        }
        if ($row['inventory_id'] !== $inventoryId) {
            return null;
        }
        if ($row['display_id'] !== null && $row['display_id'] !== $displayId) {
            return null;
        }

        return $row['display_id'] !== null ? 1 : 0;
    }
}
