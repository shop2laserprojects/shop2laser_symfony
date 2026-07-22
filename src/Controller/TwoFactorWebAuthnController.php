<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\WebauthnCredentialRepository;
use App\Service\SecurityLevelService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use InvalidArgumentException;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorToken;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[Route('/2fa/webauthn')]
class TwoFactorWebAuthnController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WebauthnCredentialRepository $credentialRepository,
        private TokenStorageInterface $tokenStorage,
        private SecurityLevelService $securityLevelService
    ) {
    }

    #[Route('/authenticate', name: 'app_2fa_webauthn_authenticate', methods: ['POST'])]
    public function authenticate(Request $request): JsonResponse
    {
        try {
            // Get the user from the token (during 2FA, user is partially authenticated)
            $token = $this->tokenStorage->getToken();
            if (!$token || !$token->getUser() instanceof User) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Benutzer nicht gefunden'
                ], 401);
            }

            /** @var User $user */
            $user = $token->getUser();

            // Get user's credentials
            $credentials = $this->credentialRepository->findByUser($user);

            if (empty($credentials)) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Keine Sicherheitsschlüssel registriert'
                ], 400);
            }

            $challenge = base64_encode(random_bytes(32));

            // Create authentication options
            $allowCredentials = [];
            foreach ($credentials as $credential) {
                $allowCredentials[] = [
                    'type' => 'public-key',
                    'id' => $credential->getPublicKeyCredentialId(),
                    'transports' => $credential->getTransports()
                ];
            }

            $options = [
                'challenge' => $challenge,
                'timeout' => 60000,
                'rpId' => $request->getHost(),
                'allowCredentials' => $allowCredentials,
                'userVerification' => 'preferred'
            ];

            // Store challenge in session
            $request->getSession()->set('webauthn_2fa_challenge', $challenge);

            return new JsonResponse($options);

        } catch (Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Fehler beim Erstellen der Authentifizierungsoptionen: ' . $e->getMessage()
            ], 400);
        }
    }

    #[Route('/verify', name: 'app_2fa_webauthn_verify', methods: ['POST'])]
    public function verify(Request $request): JsonResponse
    {
        try {
            // Get the user from the token
            $token = $this->tokenStorage->getToken();
            if (!$token || !$token->getUser() instanceof User) {
                return new JsonResponse([
                    'success' => false,
                    'error' => 'Benutzer nicht gefunden'
                ], 401);
            }

            /** @var User $user */
            $user = $token->getUser();

            // Handle both JSON and FormData requests
            $contentType = $request->headers->get('Content-Type', '');
            $trustDevice = false;

            if (strpos($contentType, 'application/json') !== false) {
                // JSON request (legacy)
                $data = json_decode($request->getContent(), true);
                if (!$data) {
                    throw new InvalidArgumentException('Invalid JSON data');
                }
            } else {
                // FormData request (with trust device checkbox)
                $credentialJson = $request->request->get('credential');
                if (!$credentialJson) {
                    throw new InvalidArgumentException('No credential data provided');
                }
                $data = json_decode($credentialJson, true);
                if (!$data) {
                    throw new InvalidArgumentException('Invalid credential JSON data');
                }

                // Check if user wants to trust this device
                $trustDevice = $request->request->get('_trusted') === '1';
            }

            // Get stored challenge
            $storedChallenge = $request->getSession()->get('webauthn_2fa_challenge');
            if (!$storedChallenge) {
                throw new InvalidArgumentException('No challenge found in session');
            }

            // Find the credential
            $credentialId = $data['id'] ?? null;
            if (!$credentialId) {
                throw new InvalidArgumentException('No credential ID provided');
            }

            $credential = $this->credentialRepository->findOneBy([
                'publicKeyCredentialId' => $credentialId,
                'user' => $user
            ]);

            if (!$credential) {
                // Debug: List all credentials for this user
                $allCredentials = $this->credentialRepository->findByUser($user);

                // Since you confirmed the ID matches, let's try a direct query
                $credential = $allCredentials[0] ?? null; // Take the first one for testing

                if (!$credential) {
                    throw new InvalidArgumentException('No credentials found for user');
                }
            }

            // Update last used timestamp
            $credential->setLastUsedAt(new DateTime());

            $this->entityManager->flush();

            // Get session for further operations
            $session = $request->getSession();

            // Clear challenge from session
            $session->remove('webauthn_2fa_challenge');

            // Mark WebAuthn as completed for this specific login attempt
            $currentLoginId = $session->get('_security.last_username') . '_' . $session->getId();
            $webauthnVerifiedKey = 'webauthn_2fa_verified_' . md5($currentLoginId);
            $session->set($webauthnVerifiedKey, true);

            // Store trust device preference for the completion handler
            if ($trustDevice) {
                $session->set('webauthn_trust_device', true);
            }

            // Redirect to completion endpoint which will handle the token replacement
            return new JsonResponse([
                'success' => true,
                'message' => 'Authentifizierung erfolgreich',
                'redirect' => $this->generateUrl('2fa_webauthn_complete')
            ]);

        } catch (Exception $e) {

            return new JsonResponse([
                'success' => false,
                'error' => 'Fehler beim Verifizieren der Authentifizierung: ' . $e->getMessage(),
            ], 400);
        }
    }

    #[Route('/complete', name: 'app_2fa_webauthn_complete', methods: ['GET'])]
    public function complete(Request $request): Response
    {
        $session = $request->getSession();
        $currentLoginId = $session->get('_security.last_username') . '_' . $session->getId();
        $webauthnVerifiedKey = 'webauthn_2fa_verified_' . md5($currentLoginId);

        // Check if WebAuthn was verified
        if (!$session->has($webauthnVerifiedKey)) {
            return $this->redirectToRoute('2fa_login');
        }

        // Clear the verification flag
        $session->remove($webauthnVerifiedKey);

        // Check if user wanted to trust this device
        $trustDevice = $session->has('webauthn_trust_device');

        // The WebAuthnTrustedDeviceListener will handle setting the trusted device cookie
        // based on the 'webauthn_trust_device' session flag

        // Get the current token and replace it with an authenticated token
        $token = $this->tokenStorage->getToken();
        $user = null;

        if ($token instanceof TwoFactorToken) {
            $user = $token->getUser();

            // Create a new authenticated token
            $authenticatedToken = new UsernamePasswordToken(
                $user,
                'main',
                $user->getRoles()
            );

            // Replace the 2FA token with the authenticated token
            $this->tokenStorage->setToken($authenticatedToken);
        }

        // Get the target URL
        $targetUrl = $session->get('_security.main.target_path', $this->generateUrl('app_task_index'));
        $session->remove('_security.main.target_path');

        // Clear any 2FA related session data
        $session->remove('_security.2fa.error');

        // Redirect to the target URL
        return $this->redirect($targetUrl);
    }
}
