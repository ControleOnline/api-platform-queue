<?php

namespace ControleOnline\Service;

use Doctrine\ORM\QueryBuilder;

/**
 * Company isolation for the DisplayInventoryIntegration API resource
 * (app-community#2084 security review). FilterCollectionByExtension resolves
 * this service by entity name and calls securityFilter() on both collection
 * and item queries, so a user only reads routing rows of companies they can
 * access — same rule as DisplayService.
 */
class DisplayInventoryIntegrationService
{
    public function __construct(
        private PeopleService $PeopleService
    ) {}

    public function securityFilter(QueryBuilder $queryBuilder, $resourceClass = null, $applyTo = null, $rootAlias = null): void
    {
        $this->PeopleService->checkCompany('company', $queryBuilder, $resourceClass, $applyTo, $rootAlias);
    }
}
