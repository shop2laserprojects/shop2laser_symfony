<?php

namespace App\Controller;

use App\Repository\WebauthnCredentialRepository;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorToken;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class TwoFactorController extends AbstractController
{
    public function __construct(
        private WebauthnCredentialRepository $credentialRepository,
        private TokenStorageInterface $tokenStorage
    ) {
    }

    #[Route('/2fa/webauthn/complete', name: '2fa_webauthn_complete', methods: ['POST'])]
    public function completeWebAuthn(Request $request): Response
    {
        $session = $request->getSession();
        $currentLoginId = $session->get('_security.last_username') . '_' . $session->getId();
        $webauthnVerifiedKey = 'webauthn_2fa_verified_' . md5($currentLoginId);

        if ($session->has($webauthnVerifiedKey)) {
            // Remove the verification flag
            $session->remove($webauthnVerifiedKey);

            // Get the current token
            $token = $this->tokenStorage->getToken();

            if ($token instanceof TwoFactorToken) {
                // Create a new authenticated token
                $authenticatedToken = new UsernamePasswordToken(
                    $token->getUser(),
                    'main',
                    $token->getUser()->getRoles()
                );

                // Replace the 2FA token with the authenticated token
                $this->tokenStorage->setToken($authenticatedToken);

                // Get the target URL
                $targetUrl = $session->get('_security.main.target_path', $this->generateUrl('app_task_index'));
                $session->remove('_security.main.target_path');

                return $this->json([
                    'success' => true,
                    'redirect' => $targetUrl
                ]);
            }
        }

        return $this->json([
            'success' => false,
            'message' => 'WebAuthn verification not found'
        ], 400);
    }

    #[Route('/2fa/cancel', name: '2fa_cancel', methods: ['POST'])]
    public function cancel(Request $request): Response
    {
        // Clear the session to cancel 2FA process
        $session = $request->getSession();
        $session->invalidate();

        // Redirect to login page
        return $this->redirectToRoute('app_login');
    }
}
