<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\WebauthnCredential;
use App\Repository\WebauthnCredentialRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/profile/security/webauthn')]
#[IsGranted('ROLE_USER')]
class WebAuthnController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WebauthnCredentialRepository $credentialRepository,
        private TranslatorInterface $translator
    ) {
    }

    #[Route('/register', name: 'app_webauthn_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        try {
            // Create basic registration options
            $challenge = base64_encode(random_bytes(32));

            // Store challenge in session
            $request->getSession()->set('webauthn_creation_challenge', $challenge);

            // Basic WebAuthn registration options
            $options = [
                'rp' => [
                    'name' => 'SHOP2LASER',
                    'id' => $request->getHost()
                ],
                'user' => [
                    'id' => base64_encode($user->getUuid()),
                    'name' => $user->getEmailAddress(),
                    'displayName' => $user->getEmailAddress()
                ],
                'challenge' => $challenge,
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => -7],   // ES256
                    ['type' => 'public-key', 'alg' => -35],  // ES384
                    ['type' => 'public-key', 'alg' => -36],  // ES512
                    ['type' => 'public-key', 'alg' => -8],   // EdDSA
                    ['type' => 'public-key', 'alg' => -257]  // RS256
                ],
                'timeout' => 60000,
                'excludeCredentials' => [],
                'authenticatorSelection' => [
                    'authenticatorAttachment' => 'cross-platform',
                    'residentKey' => 'discouraged',
                    'userVerification' => 'discouraged'
                ],
                'attestation' => 'none'
            ];

            // Exclude existing credentials
            $existingCredentials = $this->credentialRepository->findByUser($user);
            foreach ($existingCredentials as $credential) {
                $options['excludeCredentials'][] = [
                    'type' => 'public-key',
                    'id' => $credential->getPublicKeyCredentialId()
                ];
            }

            return new JsonResponse($options);

        } catch (Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $this->translator->trans('webauthn.error.registration_options', [],
                        'security') . ': ' . $e->getMessage()
            ], 400);
        }
    }

    #[Route('/register/verify', name: 'app_webauthn_register_verify', methods: ['POST'])]
    public function verifyRegistration(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                throw new InvalidArgumentException('Invalid JSON data');
            }

            // Get stored challenge
            $storedChallenge = $request->getSession()->get('webauthn_creation_challenge');
            if (!$storedChallenge) {
                throw new InvalidArgumentException('No challenge found in session');
            }

            // Get the name from the request data
            $keyName = $data['name'] ?? 'Security Key ' . (count($user->getWebauthnCredentials()) + 1);

            // Basic validation - in a real implementation, you would use the WebAuthn library
            // For now, we'll create a placeholder credential
            $webauthnCredential = new WebauthnCredential();
            $webauthnCredential->setId(bin2hex(random_bytes(16)));
            $webauthnCredential->setUser($user);
            $webauthnCredential->setName($keyName);
            $webauthnCredential->setPublicKeyCredentialId($data['id'] ?? 'placeholder');
            $webauthnCredential->setType('public-key');
            $webauthnCredential->setTransports(['usb', 'nfc']);
            $webauthnCredential->setAttestationType('none');
            $webauthnCredential->setCredentialPublicKey('placeholder');
            $webauthnCredential->setUserHandle($user->getUuid());
            $webauthnCredential->setCounter(0);

            $this->entityManager->persist($webauthnCredential);
            $this->entityManager->flush();

            // Clear challenge from session
            $request->getSession()->remove('webauthn_creation_challenge');

            return new JsonResponse([
                'success' => true,
                'message' => $this->translator->trans('webauthn.success.registered', [], 'security')
            ]);

        } catch (Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $this->translator->trans('webauthn.error.verification', [],
                        'security') . ': ' . $e->getMessage()
            ], 400);
        }
    }

    #[Route('/remove/{id}', name: 'app_webauthn_remove', methods: ['DELETE', 'POST'])]
    public function remove(string $id): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        try {
            $credential = $this->credentialRepository->findOneBy([
                'id' => $id,
                'user' => $user
            ]);

            if (!$credential) {
                return new JsonResponse([
                    'success' => false,
                    'error' => $this->translator->trans('webauthn.error.not_found', [], 'security')
                ], 404);
            }

            $this->entityManager->remove($credential);
            $this->entityManager->flush();

            return new JsonResponse([
                'success' => true,
                'message' => $this->translator->trans('webauthn.success.removed', [], 'security')
            ]);

        } catch (Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $this->translator->trans('webauthn.error.remove', [], 'security') . ': ' . $e->getMessage()
            ], 400);
        }
    }

    #[Route('/authenticate', name: 'app_webauthn_authenticate', methods: ['POST'])]
    public function authenticate(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        try {
            // Get user's credentials
            $credentials = $this->credentialRepository->findByUser($user);

            if (empty($credentials)) {
                return new JsonResponse([
                    'success' => false,
                    'error' => $this->translator->trans('webauthn.error.no_credentials', [], 'security')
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
            $request->getSession()->set('webauthn_assertion_challenge', $challenge);

            return new JsonResponse($options);

        } catch (Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $this->translator->trans('webauthn.error.authentication_options', [],
                        'security') . ': ' . $e->getMessage()
            ], 400);
        }
    }

    #[Route('/authenticate/verify', name: 'app_webauthn_authenticate_verify', methods: ['POST'])]
    public function verifyAuthentication(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                throw new InvalidArgumentException('Invalid JSON data');
            }

            // Get stored challenge
            $storedChallenge = $request->getSession()->get('webauthn_assertion_challenge');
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
                throw new InvalidArgumentException('Credential not found');
            }

            // Update last used timestamp
            $credential->setLastUsedAt(new DateTime());
            $this->entityManager->flush();

            // Clear challenge from session
            $request->getSession()->remove('webauthn_assertion_challenge');

            return new JsonResponse([
                'success' => true,
                'message' => $this->translator->trans('webauthn.success.authenticated', [], 'security'),
                'redirect' => $this->generateUrl('app_task_index')
            ]);

        } catch (Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => $this->translator->trans('webauthn.error.authentication_verification', [],
                        'security') . ': ' . $e->getMessage()
            ], 400);
        }
    }
}
