<?php

namespace ControleOnline\Queue\Tests\Service;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ControleOnline\Entity\DisplayInventoryIntegration;
use ControleOnline\Entity\People;
use ControleOnline\Service\DisplayInventoryIntegrationService;
use ControleOnline\Service\PeopleService;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Company isolation of the DisplayInventoryIntegration resource
 * (app-community#2084 security review): a user of company A must not list,
 * change or create routing rows of company B.
 */
class DisplayInventoryIntegrationSecurityTest extends TestCase
{
    public function testResourceExposesOnlyReadOperations(): void
    {
        $attributes = (new \ReflectionClass(DisplayInventoryIntegration::class))->getAttributes(ApiResource::class);
        self::assertCount(1, $attributes);

        $resource = $attributes[0]->newInstance();
        $operationClasses = array_map('get_class', iterator_to_array($resource->getOperations() ?? []));
        sort($operationClasses);

        self::assertSame([Get::class, GetCollection::class], $operationClasses);
        self::assertEmpty($resource->getDenormalizationContext());
    }

    public function testNoPropertyIsWritableThroughTheSerializer(): void
    {
        $reflection = new \ReflectionClass(DisplayInventoryIntegration::class);
        foreach ($reflection->getProperties() as $property) {
            foreach ($property->getAttributes() as $attribute) {
                if (str_ends_with($attribute->getName(), '\\Groups')) {
                    self::assertNotContains('display_inventory_integration:write', $attribute->getArguments()[0], $property->getName());
                }
            }
        }
    }

    public function testSecurityFilterDelegatesToCompanyCheck(): void
    {
        $queryBuilder = $this->createStub(QueryBuilder::class);
        $peopleService = $this->createMock(PeopleService::class);
        $peopleService->expects(self::once())
            ->method('checkCompany')
            ->with('company', $queryBuilder, DisplayInventoryIntegration::class, 'justoneitem', 'o');

        (new DisplayInventoryIntegrationService($peopleService))
            ->securityFilter($queryBuilder, DisplayInventoryIntegration::class, 'justoneitem', 'o');
    }

    public function testUserOfCompanyAOnlySeesCompanyARows(): void
    {
        $companyA = $this->createStub(People::class);
        $companyA->method('getId')->willReturn(10);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->expects(self::once())->method('andWhere')->with('o.company IN(:companies)')->willReturnSelf();
        $queryBuilder->expects(self::once())->method('setParameter')->with('companies', [10])->willReturnSelf();

        (new DisplayInventoryIntegrationService($this->peopleServiceWithCompanies([$companyA])))
            ->securityFilter($queryBuilder, DisplayInventoryIntegration::class, 'collection', 'o');
    }

    public function testUserWithoutCompanySeesNothing(): void
    {
        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->expects(self::once())->method('andWhere')->with('1 = 0')->willReturnSelf();

        (new DisplayInventoryIntegrationService($this->peopleServiceWithCompanies([])))
            ->securityFilter($queryBuilder, DisplayInventoryIntegration::class, 'collection', 'o');
    }

    /**
     * Real PeopleService::checkCompany with only the accessible-companies
     * lookup stubbed, so the test covers the actual WHERE clause.
     */
    private function peopleServiceWithCompanies(array $companies): PeopleService
    {
        $peopleService = $this->createPartialMock(PeopleService::class, ['getMyCompanies']);
        $peopleService->method('getMyCompanies')->willReturn($companies);

        $requestStack = new RequestStack();
        $requestStack->push(new Request());
        (new \ReflectionProperty(PeopleService::class, 'requestStack'))->setValue($peopleService, $requestStack);

        return $peopleService;
    }
}
