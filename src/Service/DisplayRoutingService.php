<?php

namespace ControleOnline\Service;

use ControleOnline\Entity\Display;
use ControleOnline\Entity\DisplayInventoryIntegration;
use ControleOnline\Entity\Inventory;
use ControleOnline\Entity\People;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reads/writes the warehouse x display x integration matrix
 * (api-platform-queue#24) and resolves it through DisplayRoutingRules.
 * Picking (api-platform-integration) and the display configuration screen
 * (ui-ppc) both go through here, so the rule exists exactly once.
 */
class DisplayRoutingService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {}

    /**
     * Configured cells of a company, as plain rows for DisplayRoutingRules.
     *
     * @return list<array{display_id: ?int, inventory_id: ?int, integration_key: string, enabled: bool}>
     */
    public function rows(People $company): array
    {
        $cells = $this->entityManager->getRepository(DisplayInventoryIntegration::class)
            ->findBy(['company' => $company]);

        return array_map(static fn (DisplayInventoryIntegration $cell): array => [
            'display_id' => $cell->getDisplay()?->getId() ? (int) $cell->getDisplay()->getId() : null,
            'inventory_id' => $cell->getInventory()?->getId() ? (int) $cell->getInventory()->getId() : null,
            'integration_key' => $cell->getIntegrationKey(),
            'enabled' => $cell->isEnabled(),
        ], $cells);
    }

    /**
     * Whether an item of this warehouse/channel goes to this display's
     * picking/conference. $inventory: {id, type, name} when known.
     *
     * @param ?array{id?: ?int, type?: ?string, name?: ?string} $inventory
     * @param ?list<array> $rows preloaded cells (avoids one query per line)
     */
    public function isEnabled(People $company, ?int $displayId, ?array $inventory, ?string $channel, ?array $rows = null): bool
    {
        return DisplayRoutingRules::isEnabled($rows ?? $this->rows($company), $displayId, $inventory, $channel);
    }

    /**
     * Effective matrix for the configuration screen: every warehouse of the
     * company and every known channel, resolved for this display (or for the
     * company rule when $displayId is null).
     */
    public function matrix(People $company, ?int $displayId): array
    {
        $rows = $this->rows($company);

        $inventories = $this->entityManager->getRepository(Inventory::class)
            ->findBy(['people' => $company], ['inventory' => 'ASC']);
        $inventoryRows = [];
        foreach ($inventories as $inventory) {
            $info = [
                'id' => (int) $inventory->getId(),
                'type' => (string) $inventory->getType(),
                'name' => (string) $inventory->getInventory(),
            ];
            $inventoryRows[] = $info + [
                'fulfillment' => DisplayRoutingRules::isFulfillmentInventory($info['type'], $info['name']),
                'enabled' => DisplayRoutingRules::warehouseEnabled($rows, $displayId, $info),
            ];
        }

        $channelRows = [];
        foreach (DisplayRoutingRules::CHANNELS as $key => $label) {
            $channelRows[] = [
                'key' => $key,
                'label' => $label,
                'enabled' => DisplayRoutingRules::channelEnabled($rows, $displayId, $key),
            ];
        }

        return [
            'provider_id' => (int) $company->getId(),
            'display_id' => $displayId,
            'channels' => $channelRows,
            'inventories' => $inventoryRows,
            'rows' => $rows,
        ];
    }

    /**
     * Saves the screen state for one display (or the company rule when
     * $displayId is null): channel checkboxes become (display, all
     * warehouses, channel) cells plus the all-channels cell, warehouse
     * checkboxes become (display, warehouse, all channels) cells. Raw cells
     * may also be sent in $rawRows for finer combinations.
     *
     * @param array<string, bool> $channels
     * @param array<int|string, bool> $inventories
     * @param list<array{display_id?: ?int, inventory_id?: ?int, integration_key?: ?string, enabled?: bool}> $rawRows
     */
    public function save(People $company, ?int $displayId, array $channels, array $inventories, array $rawRows = []): array
    {
        $display = $this->resolveDisplay($company, $displayId);

        foreach ($channels as $key => $enabled) {
            $this->upsert($company, $display, null, (string) $key, (bool) $enabled);
        }
        if ($channels !== []) {
            // Unknown channels follow the all-channels cell: only on when
            // every known channel is on ("display X only Mercado Livre"
            // keeps Amazon and anything else out).
            $this->upsert($company, $display, null, '', !in_array(false, array_map('boolval', $channels), true));
        }

        foreach ($inventories as $inventoryId => $enabled) {
            $inventory = $this->entityManager->getRepository(Inventory::class)->find((int) $inventoryId);
            if (!$inventory instanceof Inventory || $inventory->getPeople()?->getId() !== $company->getId()) {
                continue;
            }
            $this->upsert($company, $display, $inventory, '', (bool) $enabled);
        }

        foreach ($rawRows as $row) {
            $rowDisplay = $this->resolveDisplay(
                $company,
                isset($row['display_id']) && (int) $row['display_id'] > 0 ? (int) $row['display_id'] : null
            );
            $inventory = null;
            if (!empty($row['inventory_id'])) {
                $inventory = $this->entityManager->getRepository(Inventory::class)->find((int) $row['inventory_id']);
                if (!$inventory instanceof Inventory || $inventory->getPeople()?->getId() !== $company->getId()) {
                    continue;
                }
            }
            $this->upsert($company, $rowDisplay, $inventory, (string) ($row['integration_key'] ?? ''), (bool) ($row['enabled'] ?? false));
        }

        $this->entityManager->flush();

        return $this->matrix($company, $displayId);
    }

    private function resolveDisplay(People $company, ?int $displayId): ?Display
    {
        if (!$displayId) {
            return null;
        }
        $display = $this->entityManager->getRepository(Display::class)->find($displayId);
        if (!$display instanceof Display || $display->getCompany()?->getId() !== $company->getId()) {
            throw new \InvalidArgumentException('display_not_found');
        }

        return $display;
    }

    private function upsert(People $company, ?Display $display, ?Inventory $inventory, string $channel, bool $enabled): void
    {
        $key = DisplayRoutingRules::normalizeIntegrationKey($channel);
        $cell = $this->entityManager->getRepository(DisplayInventoryIntegration::class)->findOneBy([
            'company' => $company,
            'display' => $display,
            'inventory' => $inventory,
            'integrationKey' => $key,
        ]);
        if (!$cell instanceof DisplayInventoryIntegration) {
            $cell = (new DisplayInventoryIntegration())
                ->setCompany($company)
                ->setDisplay($display)
                ->setInventory($inventory)
                ->setIntegrationKey($key);
            $this->entityManager->persist($cell);
        }
        $cell->setEnabled($enabled);
    }
}
