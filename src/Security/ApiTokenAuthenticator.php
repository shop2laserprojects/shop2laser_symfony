<?php

namespace App\Security;

use App\Service\ApiTokenService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Core\User\UserInterface;

class ApiTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private ApiTokenService $apiTokenService,
        private LoggerInterface $logger
    ) {
    }

    public function supports(Request $request): ?bool
    {
        // Only support requests to API endpoints
        return str_starts_with($request->getPathInfo(), '/api/');
    }

    public function authenticate(Request $request): Passport
    {
        $token = $this->extractTokenFromRequest($request);

        if (!$token) {
            throw new CustomUserMessageAuthenticationException('No API token provided');
        }

        // Validate token format
        if (!$this->isValidTokenFormat($token)) {
            $this->logger->warning('Invalid API token format', [
                'token_prefix' => substr($token, 0, 10) . '...',
                'client_ip' => $request->getClientIp(),
                'user_agent' => $request->headers->get('User-Agent')
            ]);
            throw new CustomUserMessageAuthenticationException('Invalid API token format');
        }

        return new SelfValidatingPassport(
            new UserBadge($token, function (string $token) use ($request) {
                $user = $this->apiTokenService->validateToken($token);

                if (!$user) {
                    $this->logger->warning('API token validation failed', [
                        'token_prefix' => substr($token, 0, 10) . '...',
                        'client_ip' => $request->getClientIp(),
                        'user_agent' => $request->headers->get('User-Agent')
                    ]);
                    throw new CustomUserMessageAuthenticationException('Invalid API token');
                }

                return $user;
            })
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // Return null to continue the request
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse([
            'error' => 'Authentication failed',
            'message' => $exception->getMessageKey()
        ], Response::HTTP_UNAUTHORIZED);
    }

    /**
     * Extract token from request headers
     */
    private function extractTokenFromRequest(Request $request): ?string
    {
        // Try Authorization: Bearer header first
        $authHeader = $request->headers->get('Authorization');
        if ($authHeader && str_starts_with($authHeader, 'Bearer ')) {
            return substr($authHeader, 7);
        }

        // Try X-API-Key header as fallback
        $apiKeyHeader = $request->headers->get('X-API-Key');
        if ($apiKeyHeader) {
            return $apiKeyHeader;
        }

        // Try X-API-TOKEN header as additional fallback
        $apiTokenHeader = $request->headers->get('X-API-TOKEN');
        if ($apiTokenHeader) {
            return $apiTokenHeader;
        }

        return null;
    }

    /**
     * Validate token format (should start with s2l_)
     */
    private function isValidTokenFormat(string $token): bool
    {
        // Should match: s2l_env_randomstring
        return preg_match('/^s2l_[a-z]+_[a-f0-9]{48}$/', $token) === 1;
    }
}
