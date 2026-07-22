<?php

namespace App\Controller;

use App\Config\ApiServices;
use App\Entity\ApiCredential;
use App\Entity\User;
use App\Repository\ApiCredentialRepository;
use App\Service\EncryptionService;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/etsy')]
#[IsGranted('ROLE_USER')]
class EtsyAuthController extends AbstractController
{
    private const ETSY_OAUTH_URL = 'https://www.etsy.com/oauth/connect';
    private const ETSY_TOKEN_URL = 'https://api.etsy.com/v3/public/oauth/token';
    private const ETSY_API_SCOPES = 'transactions_r listings_r shops_r';

    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private EntityManagerInterface $entityManager,
        private EncryptionService $encryptionService,
        private UuidService $uuidService,
        private TranslatorInterface $translator,
        private string $etsyClientId,
        private string $etsyClientSecret
    ) {
    }

    #[Route('/connect', name: 'app_etsy_connect')]
    public function connect(Request $request): Response
    {
        // Generate a random state parameter for CSRF protection
        $state = bin2hex(random_bytes(16));

        // Store state in session for verification when user returns
        $request->getSession()->set('etsy_oauth_state', $state);

        // Generate the redirect URL to Etsy OAuth
        $redirectUri = $this->generateUrl('app_etsy_callback', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // Build the OAuth URL
        $oauthUrl = self::ETSY_OAUTH_URL . '?' . http_build_query([
                'response_type' => 'code',
                'client_id' => $this->etsyClientId,
                'redirect_uri' => $redirectUri,
                'scope' => self::ETSY_API_SCOPES,
                'state' => $state
            ]);

        // Redirect to Etsy for authorization
        return $this->redirect($oauthUrl);
    }

    #[Route('/callback', name: 'app_etsy_callback')]
    public function callback(Request $request): Response
    {
        // Verify state parameter to prevent CSRF attacks
        $state = $request->query->get('state');
        $sessionState = $request->getSession()->get('etsy_oauth_state');

        if (!$state || $state !== $sessionState) {
            $this->addFlash('error', $this->translator->trans('etsy.auth.invalid_state', [], 'profile'));
            return $this->redirectToRoute('app_profile_api_credentials');
        }

        // Clear the state from session
        $request->getSession()->remove('etsy_oauth_state');

        // Get the authorization code
        $code = $request->query->get('code');

        if (!$code) {
            $this->addFlash('error', $this->translator->trans('etsy.auth.missing_code', [], 'profile'));
            return $this->redirectToRoute('app_profile_api_credentials');
        }

        // Exchange the code for access token
        try {
            $redirectUri = $this->generateUrl('app_etsy_callback', [], UrlGeneratorInterface::ABSOLUTE_URL);
            $client = HttpClient::create();

            $response = $client->request('POST', self::ETSY_TOKEN_URL, [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded'
                ],
                'body' => [
                    'grant_type' => 'authorization_code',
                    'client_id' => $this->etsyClientId,
                    'redirect_uri' => $redirectUri,
                    'code' => $code,
                    'code_verifier' => 'code_verifier' // Only needed if using PKCE
                ]
            ]);

            $data = $response->toArray();

            // Store tokens in database
            $this->saveEtsyCredentials($data);

            $this->addFlash('success', $this->translator->trans('etsy.auth.connection_success', [], 'profile'));
        } catch (Exception $e) {
            $this->addFlash('error',
                $this->translator->trans('etsy.auth.token_error', [], 'profile') . ': ' . $e->getMessage());
        }

        return $this->redirectToRoute('app_api_credentials');
    }

    private function saveEtsyCredentials(array $tokenData): void
    {
        /** @var User $user */
        $user = $this->getUser();

        // Check if user already has Etsy credentials
        $credential = $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => ApiServices::ETSY
        ]);

        // If not, create new credentials
        if (!$credential) {
            $credential = new ApiCredential();
            $credential->setUuid($this->uuidService->generateUuid());
            $credential->setUser($user);
            $credential->setService(ApiServices::ETSY);
            $credential->setUsername('oauth'); // Using 'oauth' as a placeholder
            $credential->setCtime(new DateTime());
        }

        // Store the access token as the password (it will be encrypted)
        $credential->setPassword($tokenData['access_token']);

        // Store refresh token and other data in additionalParams
        $additionalParams = [
            'refresh_token' => $tokenData['refresh_token'],
            'expires_in' => $tokenData['expires_in'],
            'token_type' => $tokenData['token_type'],
            'expires_at' => time() + $tokenData['expires_in']
        ];

        $credential->setAdditionalParams($additionalParams);
        $credential->setMtime(new DateTime());

        $this->entityManager->persist($credential);
        $this->entityManager->flush();
    }

    #[Route('/refresh', name: 'app_etsy_refresh')]
    public function refreshToken(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Get the user's Etsy credentials
        $credential = $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => ApiServices::ETSY
        ]);

        if (!$credential) {
            $this->addFlash('error', $this->translator->trans('etsy.auth.no_credentials', [], 'profile'));
            return $this->redirectToRoute('app_api_credentials');
        }

        $additionalParams = $credential->getAdditionalParams();

        if (!isset($additionalParams['refresh_token'])) {
            $this->addFlash('error', $this->translator->trans('etsy.auth.missing_refresh_token', [], 'profile'));
            return $this->redirectToRoute('app_api_credentials');
        }

        try {
            $client = HttpClient::create();

            $response = $client->request('POST', self::ETSY_TOKEN_URL, [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded'
                ],
                'body' => [
                    'grant_type' => 'refresh_token',
                    'client_id' => $this->etsyClientId,
                    'refresh_token' => $additionalParams['refresh_token']
                ]
            ]);

            $data = $response->toArray();

            // Update tokens in database
            $this->saveEtsyCredentials($data);

            $this->addFlash('success', $this->translator->trans('etsy.auth.token_refreshed', [], 'profile'));
        } catch (Exception $e) {
            $this->addFlash('error',
                $this->translator->trans('etsy.auth.refresh_error', [], 'profile') . ': ' . $e->getMessage());
        }

        return $this->redirectToRoute('app_api_credentials');
    }
}
