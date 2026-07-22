<?php

namespace App\Service;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Repository\ApiTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class ApiTokenService
{
    private const TOKEN_PREFIX = 's2l';
    private const TOKEN_LENGTH = 32;
    private const MAX_TOKENS_PER_USER = 10;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ApiTokenRepository $apiTokenRepository,
        private UuidService $uuidService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Generate a new API token for a user
     */
    public function generateToken(
        User $user,
        string $name,
        array $permissions = ['order:import'],
        ?\DateTimeImmutable $expiresAt = null,
        int $rateLimit = 100,
        ?array $ipWhitelist = null
    ): array {
        // Check token limit per user
        $activeTokenCount = $this->apiTokenRepository->countActiveByUser($user);
        if ($activeTokenCount >= self::MAX_TOKENS_PER_USER) {
            throw new \RuntimeException('Maximum number of API tokens reached');
        }

        // Generate random token
        $environment = $_ENV['APP_ENV'] ?? 'dev';
        $randomBytes = random_bytes(24);
        $plainToken = self::TOKEN_PREFIX . '_' . $environment . '_' . bin2hex($randomBytes);

        // SECURE: Use SHA256 for fast lookup + Argon2ID for verification
        $tokenHash = hash('sha256', $plainToken);
        $tokenSecret = password_hash($plainToken, PASSWORD_ARGON2ID);

        // Create token entity
        $apiToken = new ApiToken();
        $apiToken->setUuid($this->uuidService->generateUuid());
        $apiToken->setUser($user);
        $apiToken->setTokenHash($tokenHash);
        $apiToken->setTokenSecret($tokenSecret);
        $apiToken->setName($name);
        $apiToken->setPermissions($permissions);
        $apiToken->setRateLimit($rateLimit);
        $apiToken->setIpWhitelist($ipWhitelist);
        $apiToken->setExpiresAt($expiresAt);

        $this->entityManager->persist($apiToken);
        $this->entityManager->flush();

        $this->logger->info('API token generated', [
            'user_id' => $user->getUuid(),
            'token_id' => $apiToken->getUuid(),
            'token_name' => $name,
            'permissions' => $permissions
        ]);

        return [
            'token' => $plainToken,
            'entity' => $apiToken
        ];
    }

    /**
     * Validate a token and return associated user
     * SECURE: Direct hash lookup instead of iteration over all tokens
     */
    public function validateToken(string $plainToken): ?User
    {
        // SECURE: Direct lookup by SHA256 hash - no iteration needed!
        $tokenHash = hash('sha256', $plainToken);

        $token = $this->entityManager->getRepository(ApiToken::class)
            ->createQueryBuilder('t')
            ->where('t.tokenHash = :tokenHash')
            ->andWhere('t.isActive = true')
            ->andWhere('t.expiresAt IS NULL OR t.expiresAt > :now')
            ->setParameter('tokenHash', $tokenHash)
            ->setParameter('now', new \DateTimeImmutable())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$token) {
            return null;
        }

        // Additional verification with Argon2ID (defense in depth)
        if (!password_verify($plainToken, $token->getTokenSecret())) {
            $this->logger->warning('API token failed secondary verification', [
                'token_id' => $token->getUuid(),
                'client_ip' => $_SERVER['REMOTE_ADDR'] ?? null
            ]);
            return null;
        }

        // Check IP whitelist if configured
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? null;
        if ($clientIp && !$token->isIpAllowed($clientIp)) {
            $this->logger->warning('API token used from unauthorized IP', [
                'token_id' => $token->getUuid(),
                'client_ip' => $clientIp,
                'allowed_ips' => $token->getIpWhitelist()
            ]);
            return null;
        }

        // Update last used timestamp
        $token->updateLastUsed();
        $this->entityManager->flush();

        return $token->getUser();
    }

    /**
     * Revoke a token
     */
    public function revokeToken(ApiToken $token): void
    {
        $token->setIsActive(false);
        $this->entityManager->flush();

        $this->logger->info('API token revoked', [
            'token_id' => $token->getUuid(),
            'token_name' => $token->getName(),
            'user_id' => $token->getUser()->getUuid()
        ]);
    }

    /**
     * Rotate a token (generate new, revoke old)
     */
    public function rotateToken(ApiToken $oldToken): array
    {
        $user = $oldToken->getUser();

        // Generate new token with same settings
        $newTokenData = $this->generateToken(
            $user,
            $oldToken->getName() . ' (rotated)',
            $oldToken->getPermissions() ?? ['order:import'],
            $oldToken->getExpiresAt(),
            $oldToken->getRateLimit(),
            $oldToken->getIpWhitelist()
        );

        // Revoke old token
        $this->revokeToken($oldToken);

        $this->logger->info('API token rotated', [
            'old_token_id' => $oldToken->getUuid(),
            'new_token_id' => $newTokenData['entity']->getUuid(),
            'user_id' => $user->getUuid()
        ]);

        return $newTokenData;
    }

    /**
     * Log API token usage for rate limiting
     */
    public function logUsage(ApiToken $token, string $endpoint, string $method = 'POST'): void
    {
        $this->logger->info('API token used', [
            'token_id' => $token->getUuid(),
            'user_id' => $token->getUser()->getUuid(),
            'endpoint' => $endpoint,
            'method' => $method,
            'client_ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    }

    /**
     * Check if a token has a specific permission
     */
    public function hasPermission(ApiToken $token, string $permission): bool
    {
        return $token->hasPermission($permission);
    }

    /**
     * Clean up expired tokens
     */
    public function cleanupExpiredTokens(): int
    {
        return $this->apiTokenRepository->cleanupExpiredTokens();
    }
}
