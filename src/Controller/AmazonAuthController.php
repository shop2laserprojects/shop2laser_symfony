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
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/amazon')]
#[IsGranted('ROLE_USER')]
class AmazonAuthController extends AbstractController
{
    private const AMAZON_OAUTH_URL = 'https://sellercentral.amazon.com/apps/authorize/consent';
    private const AMAZON_TOKEN_URL = 'https://api.amazon.com/auth/o2/token';
    private const AMAZON_API_SCOPES = 'sellingpartnerapi::notifications sellingpartnerapi::orders:read sellingpartnerapi::products';

    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private EntityManagerInterface $entityManager,
        private EncryptionService $encryptionService,
        private UuidService $uuidService,
        private TranslatorInterface $translator,
        private string $amazonClientId,
        private string $amazonClientSecret,
        private RequestStack $requestStack
    ) {
    }

    #[Route('/connect', name: 'app_amazon_connect')]
    public function connect(): Response
    {
        // Redirect to region selection page first
        return $this->redirectToRoute('app_amazon_region_select');
    }

    #[Route('/region-select', name: 'app_amazon_region_select')]
    public function regionSelect(): Response
    {
        return $this->render('amazon/region_select.html.twig');
    }

    #[Route('/connect-with-region', name: 'app_amazon_connect_with_region', methods: ['POST'])]
    public function connectWithRegion(Request $request): Response
    {
        // Check CSRF token
        $submittedToken = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('amazon_region_select', $submittedToken)) {
            $this->addFlash('error', $this->translator->trans('profile.amazon.auth.invalid_csrf', [], 'profile'));
            return $this->redirectToRoute('app_amazon_region_select');
        }

        // Get selected region from form
        $region = $request->request->get('amazon_region', 'de'); // Default to Germany

        // Generate a random state parameter for OAuth state validation
        $state = bin2hex(random_bytes(16));

        // Store state and region in session for verification when user returns
        $request->getSession()->set('amazon_oauth_state', $state);
        $request->getSession()->set('amazon_region', $region);

        // Generate the redirect URL to Amazon OAuth
        $redirectUri = $this->generateUrl('app_amazon_callback', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // Determine the correct OAuth URL based on region
        $oauthUrl = $this->getRegionalOAuthUrl($region) . '?' . http_build_query([
                'application_id' => $this->amazonClientId,
                'state' => $state,
                'version' => 'beta',
                'redirect_uri' => $redirectUri
            ]);

        // Redirect to Amazon for authorization
        return $this->redirect($oauthUrl);
    }

    private function getRegionalOAuthUrl(string $region): string
    {
        $regionMap = [
            'de' => 'https://sellercentral.amazon.de/apps/authorize/consent',
            'uk' => 'https://sellercentral.amazon.co.uk/apps/authorize/consent',
            'us' => 'https://sellercentral.amazon.com/apps/authorize/consent',
            'fr' => 'https://sellercentral.amazon.fr/apps/authorize/consent',
            'it' => 'https://sellercentral.amazon.it/apps/authorize/consent',
            'es' => 'https://sellercentral.amazon.es/apps/authorize/consent'
        ];

        return $regionMap[$region] ?? 'https://sellercentral.amazon.de/apps/authorize/consent';
    }

    #[Route('/callback', name: 'app_amazon_callback')]
    public function callback(Request $request): Response
    {
        // Verify state parameter to prevent CSRF attacks
        $state = $request->query->get('state');
        $sessionState = $request->getSession()->get('amazon_oauth_state');

        if (!$state || $state !== $sessionState) {
            $this->addFlash('error', $this->translator->trans('amazon.auth.invalid_state', [], 'profile'));
            return $this->redirectToRoute('app_api_credentials');
        }

        // Clear the state from session
        $request->getSession()->remove('amazon_oauth_state');

        // Get the authorization code
        $spApiAuthCode = $request->query->get('spapi_oauth_code');

        if (!$spApiAuthCode) {
            $this->addFlash('error', $this->translator->trans('amazon.auth.missing_code', [], 'profile'));
            return $this->redirectToRoute('app_api_credentials');
        }

        // Exchange the code for access token
        try {
            $redirectUri = $this->generateUrl('app_amazon_callback', [], UrlGeneratorInterface::ABSOLUTE_URL);
            $client = HttpClient::create();

            $response = $client->request('POST', self::AMAZON_TOKEN_URL, [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded'
                ],
                'body' => [
                    'grant_type' => 'authorization_code',
                    'code' => $spApiAuthCode,
                    'redirect_uri' => $redirectUri,
                    'client_id' => $this->amazonClientId,
                    'client_secret' => $this->amazonClientSecret
                ]
            ]);

            $data = $response->toArray();

            // Store tokens in database
            $this->saveAmazonCredentials($data);

            $this->addFlash('success', $this->translator->trans('amazon.auth.connection_success', [], 'profile'));
        } catch (Exception $e) {
            $this->addFlash('error',
                $this->translator->trans('amazon.auth.token_error', [], 'profile') . ': ' . $e->getMessage());
        }

        return $this->redirectToRoute('app_api_credentials');
    }

    private function saveAmazonCredentials(array $tokenData): void
    {
        /** @var User $user */
        $user = $this->getUser();

        // Get region from session (set during region selection)
        $region = $this->requestStack->getSession()->get('amazon_region', 'de');

        // Remove region from session after use
        $this->requestStack->getSession()->remove('amazon_region');

        // Check if user already has Amazon credentials
        $credential = $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => ApiServices::AMAZON
        ]);

        // If not, create new credentials
        if (!$credential) {
            $credential = new ApiCredential();
            $credential->setUuid($this->uuidService->generateUuid());
            $credential->setUser($user);
            $credential->setService(ApiServices::AMAZON);
            $credential->setUsername('oauth'); // Using 'oauth' as a placeholder
            $credential->setCtime(new DateTime());
        }

        // Store the access token as the password (it will be encrypted)
        $credential->setPassword($tokenData['access_token']);

        // Store refresh token, region and other data in additionalParams
        $additionalParams = [
            'refresh_token' => $tokenData['refresh_token'],
            'expires_in' => $tokenData['expires_in'],
            'token_type' => $tokenData['token_type'],
            'expires_at' => time() + $tokenData['expires_in'],
            'region' => $region
        ];

        $credential->setAdditionalParams($additionalParams);
        $credential->setMtime(new DateTime());

        $this->entityManager->persist($credential);
        $this->entityManager->flush();
    }

    #[Route('/refresh', name: 'app_amazon_refresh')]
    public function refreshToken(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Get the user's Amazon credentials
        $credential = $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => ApiServices::AMAZON
        ]);

        if (!$credential) {
            $this->addFlash('error', $this->translator->trans('amazon.auth.no_credentials', [], 'profile'));
            return $this->redirectToRoute('app_api_credentials');
        }

        $additionalParams = $credential->getAdditionalParams();

        if (!isset($additionalParams['refresh_token'])) {
            $this->addFlash('error', $this->translator->trans('amazon.auth.missing_refresh_token', [], 'profile'));
            return $this->redirectToRoute('app_api_credentials');
        }

        try {
            $client = HttpClient::create();

            $response = $client->request('POST', self::AMAZON_TOKEN_URL, [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded'
                ],
                'body' => [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $additionalParams['refresh_token'],
                    'client_id' => $this->amazonClientId,
                    'client_secret' => $this->amazonClientSecret
                ]
            ]);

            $data = $response->toArray();

            // Update tokens in database
            $this->saveAmazonCredentials($data);

            $this->addFlash('success', $this->translator->trans('amazon.auth.token_refreshed', [], 'profile'));
        } catch (Exception $e) {
            $this->addFlash('error',
                $this->translator->trans('amazon.auth.refresh_error', [], 'profile') . ': ' . $e->getMessage());
        }

        return $this->redirectToRoute('app_api_credentials');
    }
}
