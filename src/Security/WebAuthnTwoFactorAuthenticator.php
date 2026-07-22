<?php

namespace App\Security;

use App\Repository\WebauthnCredentialRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

class WebAuthnTwoFactorAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private WebauthnCredentialRepository $credentialRepository,
        private EntityManagerInterface $entityManager
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $request->getPathInfo() === '/2fa/webauthn/verify'
            && $request->isMethod('POST')
            && $request->getSession()->has('webauthn_2fa_challenge');
    }

    public function authenticate(Request $request): Passport
    {
        // Get the user from the session (during 2FA flow)
        $session = $request->getSession();
        $userIdentifier = $session->get('_security.last_username');

        if (!$userIdentifier) {
            throw new AuthenticationException('No user found in session');
        }

        // Validate WebAuthn credential
        $this->validateWebAuthnCredential($request);

        return new SelfValidatingPassport(new UserBadge($userIdentifier));
    }

    private function validateWebAuthnCredential(Request $request): void
    {
        $session = $request->getSession();

        // Get stored challenge
        $storedChallenge = $session->get('webauthn_2fa_challenge');
        if (!$storedChallenge) {
            throw new AuthenticationException('No challenge found in session');
        }

        // Get credential data
        $credentialJson = $request->request->get('credential');
        if (!$credentialJson) {
            throw new AuthenticationException('No credential data provided');
        }

        $data = json_decode($credentialJson, true);
        if (!$data) {
            throw new AuthenticationException('Invalid credential JSON data');
        }

        // Find the credential
        $credentialId = $data['id'] ?? null;
        if (!$credentialId) {
            throw new AuthenticationException('No credential ID provided');
        }

        // For now, we'll do basic validation
        // In a real implementation, you would verify the signature
        $session->remove('webauthn_2fa_challenge');
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $session = $request->getSession();

        // Get the target URL
        $targetUrl = $session->get('_security.main.target_path', '/profile');
        $session->remove('_security.main.target_path');

        // Clear 2FA session data
        $session->remove('_security.2fa.error');

        return new JsonResponse([
            'success' => true,
            'message' => 'Authentifizierung erfolgreich',
            'redirect' => $targetUrl
        ]);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse([
            'success' => false,
            'error' => 'Fehler bei der WebAuthn-Authentifizierung: ' . $exception->getMessage()
        ], 401);
    }
}
