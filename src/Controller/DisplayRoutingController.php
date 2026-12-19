<?php

namespace ControleOnline\Controller;

use ControleOnline\Entity\People;
use ControleOnline\Service\DisplayRoutingService;
use ControleOnline\Service\PeopleService;
use ControleOnline\Service\RequestPayloadService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface as Security;
use Symfony\Component\Security\Http\Attribute\Security as SecurityAttribute;

/**
 * Warehouse x display x integration matrix for the display configuration
 * screen (api-platform-queue#24): GET returns the effective channels and
 * warehouses of a display (or of the company rule), PUT saves the checkboxes.
 */
class DisplayRoutingController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly PeopleService $peopleService,
        private readonly RequestPayloadService $requestPayloadService,
        private readonly DisplayRoutingService $routingService,
    ) {}

    #[Route('/display-routing', name: 'display_routing_get', methods: ['GET'])]
    #[SecurityAttribute("is_granted('ROLE_HUMAN')")]
    public function get(Request $request): JsonResponse
    {
        $provider = $this->resolveProvider($request, []);
        if (!$provider instanceof People) {
            return new JsonResponse(['error' => 'provider_not_found'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($this->routingService->matrix(
            $provider,
            $this->requestPayloadService->normalizeOptionalNumericId($request->query->get('display_id'))
        ));
    }

    #[Route('/display-routing', name: 'display_routing_put', methods: ['PUT'])]
    #[SecurityAttribute("is_granted('ROLE_HUMAN')")]
    public function put(Request $request): JsonResponse
    {
        $payload = $this->parseJsonBody($request);
        $provider = $this->resolveProvider($request, $payload);
        if (!$provider instanceof People) {
            return new JsonResponse(['error' => 'provider_not_found'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $matrix = $this->routingService->save(
                $provider,
                $this->requestPayloadService->normalizeOptionalNumericId($payload['display_id'] ?? $request->query->get('display_id')),
                is_array($payload['channels'] ?? null) ? $payload['channels'] : [],
                is_array($payload['inventories'] ?? null) ? $payload['inventories'] : [],
                is_array($payload['rows'] ?? null) ? $payload['rows'] : [],
            );
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($matrix);
    }

    private function parseJsonBody(Request $request): array
    {
        $content = trim((string) $request->getContent());

        return $content === '' ? [] : $this->requestPayloadService->decodeJsonContent($content);
    }

    private function resolveProvider(Request $request, array $payload): ?People
    {
        $providerId = $this->requestPayloadService->normalizeOptionalNumericId(
            $payload['provider_id'] ?? $payload['company_id'] ?? $request->query->get('provider_id') ?? $request->query->get('company_id')
        );
        if (!$providerId) {
            return null;
        }

        $provider = $this->entityManager->getRepository(People::class)->find($providerId);
        $userPeople = $this->getAuthenticatedPeople();
        if (!$provider instanceof People || !$userPeople instanceof People) {
            return null;
        }

        return $userPeople->getId() === $provider->getId() || $this->peopleService->canAccessCompany($provider, $userPeople)
            ? $provider
            : null;
    }

    private function getAuthenticatedPeople(): ?People
    {
        $user = $this->security->getToken()?->getUser();
        $people = is_object($user) && method_exists($user, 'getPeople') ? $user->getPeople() : null;

        return $people instanceof People ? $people : null;
    }
}
