<?php

namespace App\Controller;

use App\Repository\ApiTokenRepository;
use App\Service\ApiTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profile/api-tokens')]
#[IsGranted('ROLE_USER')]
class ApiTokenController extends AbstractController
{
    public function __construct(
        private ApiTokenService $apiTokenService,
        private ApiTokenRepository $apiTokenRepository,
        private EntityManagerInterface $entityManager
    ) {
    }

    #[Route('', name: 'app_api_tokens', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->getUser();
        $tokens = $this->apiTokenRepository->findByUser($user);

        return $this->render('api_token/index.html.twig', [
            'tokens' => $tokens,
            'max_tokens' => 10
        ]);
    }

    #[Route('/create', name: 'app_api_tokens_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->getUser();

        // Handle both JSON and form data
        $data = null;
        if ($request->headers->get('Content-Type') === 'application/json') {
            $data = json_decode($request->getContent(), true);
        }

        $getName = function ($key, $default = null) use ($request, $data) {
            return $data ? ($data[$key] ?? $default) : $request->request->get($key, $default);
        };

        $name = $getName('name');
        if (!$name || strlen(trim($name)) < 3) {
            return $this->json(['error' => 'Token name must be at least 3 characters long'], 400);
        }

        $permissions = $getName('permissions', ['order:import']);
        if (!is_array($permissions)) {
            $permissions = ['order:import'];
        }

        // Optional expiration (in days)
        $expirationDays = $getName('expiry_days');
        $expiresAt = null;
        if ($expirationDays && is_numeric($expirationDays) && $expirationDays > 0) {
            $expiresAt = new \DateTimeImmutable('+' . (int)$expirationDays . ' days');
        }

        // Optional rate limit
        $rateLimit = (int)$getName('rate_limit', 100);
        if ($rateLimit < 1 || $rateLimit > 1000) {
            $rateLimit = 100;
        }

        // Optional IP whitelist
        $ipWhitelist = $getName('ip_whitelist');
        if ($ipWhitelist) {
            $ips = array_map('trim', explode(',', $ipWhitelist));
            $ips = array_filter($ips, function ($ip) {
                return filter_var($ip, FILTER_VALIDATE_IP);
            });
            $ipWhitelist = !empty($ips) ? $ips : null;
        } else {
            $ipWhitelist = null;
        }

        try {
            $tokenData = $this->apiTokenService->generateToken(
                $user,
                $name,
                $permissions,
                $expiresAt,
                $rateLimit,
                $ipWhitelist
            );

            return $this->json([
                'success' => true,
                'token' => $tokenData['token'],
                'token_id' => $tokenData['entity']->getUuid(),
                'message' => 'API token created successfully. Please save it now - it won\'t be shown again!'
            ]);
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/{uuid}/revoke', name: 'app_api_tokens_revoke', methods: ['POST'])]
    public function revoke(string $uuid): JsonResponse
    {
        $user = $this->getUser();
        $token = $this->apiTokenRepository->findOneBy(['uuid' => $uuid, 'user' => $user]);

        if (!$token) {
            return $this->json(['error' => 'Token not found'], 404);
        }

        $this->apiTokenService->revokeToken($token);

        return $this->json([
            'success' => true,
            'message' => 'Token revoked successfully'
        ]);
    }

    #[Route('/{uuid}/rotate', name: 'app_api_tokens_rotate', methods: ['POST'])]
    public function rotate(string $uuid): JsonResponse
    {
        $user = $this->getUser();
        $token = $this->apiTokenRepository->findOneBy(['uuid' => $uuid, 'user' => $user]);

        if (!$token) {
            return $this->json(['error' => 'Token not found'], 404);
        }

        try {
            $newTokenData = $this->apiTokenService->rotateToken($token);

            return $this->json([
                'success' => true,
                'token' => $newTokenData['token'],
                'token_id' => $newTokenData['entity']->getUuid(),
                'message' => 'Token rotated successfully. Please save the new token - it won\'t be shown again!'
            ]);
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/{uuid}', name: 'app_api_tokens_delete', methods: ['DELETE'])]
    public function delete(string $uuid): JsonResponse
    {
        $user = $this->getUser();
        $token = $this->apiTokenRepository->findOneBy(['uuid' => $uuid, 'user' => $user]);

        if (!$token) {
            return $this->json(['error' => 'Token not found'], 404);
        }

        $this->entityManager->remove($token);
        $this->entityManager->flush();

        return $this->json([
            'success' => true,
            'message' => 'Token deleted successfully'
        ]);
    }

    #[Route('/list', name: 'app_api_tokens_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->getUser();
        $tokens = $this->apiTokenRepository->findByUser($user);

        $tokenData = array_map(function ($token) {
            return [
                'uuid' => $token->getUuid(),
                'name' => $token->getName(),
                'created_at' => $token->getCreatedAt()->format('c'),
                'expires_at' => $token->getExpiresAt() ? $token->getExpiresAt()->format('c') : null,
                'last_used_at' => $token->getLastUsedAt() ? $token->getLastUsedAt()->format('c') : null,
                'is_active' => $token->getIsActive(),
                'rate_limit' => $token->getRateLimit(),
                'ip_whitelist' => $token->getIpWhitelist(),
                'permissions' => $token->getPermissions()
            ];
        }, $tokens);

        return $this->json(['tokens' => $tokenData]);
    }

    #[Route('/stats', name: 'app_api_tokens_stats', methods: ['GET'])]
    public function stats(): JsonResponse
    {
        $user = $this->getUser();
        $activeTokens = $this->apiTokenRepository->findActiveByUser($user);
        $totalTokens = $this->apiTokenRepository->findByUser($user);

        $stats = [
            'active_tokens' => count($activeTokens),
            'total_tokens' => count($totalTokens),
            'max_tokens' => 10,
            'can_create_more' => count($activeTokens) < 10
        ];

        return $this->json($stats);
    }
}
