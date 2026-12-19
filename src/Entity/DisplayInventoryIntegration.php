<?php

namespace ControleOnline\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ControleOnline\Service\DisplayRoutingRules;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * One cell of the warehouse x display x integration matrix
 * (api-platform-queue#24): whether items of a warehouse (depósito) and
 * channel go to the picking/conference of a display. display null = company
 * rule for every display; inventory null = every warehouse; integrationKey
 * '' = every channel. Resolution lives in DisplayRoutingRules; with no rows
 * the default keeps fulfillment/Full warehouses out and everything else in.
 */
#[ApiResource(
    operations: [
        new Get(security: "is_granted('ROLE_HUMAN')"),
        new GetCollection(security: "is_granted('ROLE_HUMAN')"),
        new Post(security: "is_granted('ROLE_HUMAN')"),
        new Put(security: "is_granted('ROLE_HUMAN')"),
        new Delete(security: "is_granted('ROLE_HUMAN')"),
    ],
    formats: ['jsonld', 'json', 'html', 'jsonhal'],
    normalizationContext: ['groups' => ['display_inventory_integration:read']],
    denormalizationContext: ['groups' => ['display_inventory_integration:write']]
)]
#[ApiFilter(filterClass: SearchFilter::class, properties: [
    'company' => 'exact',
    'display' => 'exact',
    'inventory' => 'exact',
    'integrationKey' => 'exact',
])]
#[ORM\Table(name: 'display_inventory_integration')]
#[ORM\Index(name: 'idx_dii_company_display', columns: ['company_id', 'display_id'])]
#[ORM\Index(name: 'idx_dii_inventory', columns: ['inventory_id'])]
#[ORM\Entity]
class DisplayInventoryIntegration
{
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[Groups(['display_inventory_integration:read', 'display_inventory_integration:write'])]
    private int $id = 0;

    #[ORM\ManyToOne(targetEntity: People::class)]
    #[ORM\JoinColumn(name: 'company_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Groups(['display_inventory_integration:read', 'display_inventory_integration:write'])]
    private ?People $company = null;

    #[ORM\ManyToOne(targetEntity: Display::class)]
    #[ORM\JoinColumn(name: 'display_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[Groups(['display_inventory_integration:read', 'display_inventory_integration:write'])]
    private ?Display $display = null;

    #[ORM\ManyToOne(targetEntity: Inventory::class)]
    #[ORM\JoinColumn(name: 'inventory_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[Groups(['display_inventory_integration:read', 'display_inventory_integration:write'])]
    private ?Inventory $inventory = null;

    #[ORM\Column(name: 'integration_key', type: 'string', length: 50, nullable: false, options: ['default' => ''])]
    #[Groups(['display_inventory_integration:read', 'display_inventory_integration:write'])]
    private string $integrationKey = '';

    #[ORM\Column(name: 'enabled', type: 'boolean', nullable: false, options: ['default' => 1])]
    #[Groups(['display_inventory_integration:read', 'display_inventory_integration:write'])]
    private bool $enabled = true;

    public function getId(): int
    {
        return $this->id;
    }

    public function getCompany(): ?People
    {
        return $this->company;
    }

    public function setCompany(?People $company): self
    {
        $this->company = $company;
        return $this;
    }

    public function getDisplay(): ?Display
    {
        return $this->display;
    }

    public function setDisplay(?Display $display): self
    {
        $this->display = $display;
        return $this;
    }

    public function getInventory(): ?Inventory
    {
        return $this->inventory;
    }

    public function setInventory(?Inventory $inventory): self
    {
        $this->inventory = $inventory;
        return $this;
    }

    public function getIntegrationKey(): string
    {
        return $this->integrationKey;
    }

    public function setIntegrationKey(?string $integrationKey): self
    {
        $this->integrationKey = DisplayRoutingRules::normalizeIntegrationKey($integrationKey);
        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;
        return $this;
    }
}
