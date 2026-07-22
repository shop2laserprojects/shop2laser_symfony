<?php

namespace App\Controller;

use App\Attribute\RequiresFeatureAccess;
use App\Config\ApiServices;
use App\Entity\ApiCredential;
use App\Entity\User;
use App\Repository\ApiCredentialRepository;
use App\Service\ApiAccessService;
use App\Service\ApiServices\ShopifyApiService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/api-credentials')]
#[IsGranted('ROLE_USER')]
class ApiCredentialsController extends AbstractController
{
    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private TranslatorInterface $translator,
        private ApiAccessService $apiAccessService,
        private ShopifyApiService $shopifyApiService
    ) {
    }

    #[Route('/shopify/order-lookup', name: 'app_shopify_order_lookup', methods: ['POST'])]
    public function shopifyOrderLookup(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Get data from JSON request body
        $data = json_decode($request->getContent(), true);
        $orderNumber = $data['orderNumber'] ?? null;

        if (!$orderNumber) {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('profile.error.order_number_required', [], 'profile')
            ]);
        }

        // Find existing Shopify credentials for this user
        $credential = $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => 'shopify'
        ]);

        if (!$credential) {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('profile.error.no_shopify_credentials', [], 'profile')
            ]);
        }

        // Initialize the Shopify API service
        $result = $this->shopifyApiService->initialize($credential);

        if (!$result) {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('profile.error.shopify_init_error', [], 'profile')
            ]);
        }

        try {
            // Search for order by order number
            $result = $this->shopifyApiService->findOrderByNumberWithDebug($orderNumber);

            if (!$result['order']) {
                return $this->json([
                    'success' => false,
                    'message' => $this->translator->trans('profile.error.order_not_found',
                        ['%order_number%' => $orderNumber], 'profile'),
                    'debug' => $result['debug'] ?? []
                ]);
            }

            $order = $result['order'];

            // We don't show customer information due to PII restrictions
            $customerName = $this->translator->trans('profile.error.customer_info_restricted', [], 'profile');

            return $this->json([
                'success' => true,
                'order' => [
                    'id' => $order['id'],
                    'name' => $order['name'],
                    'customer' => $customerName,
                    'created_at' => $order['created_at'] ?? null,
                    'line_items' => $order['line_items'] ?? []
                ]
            ]);

        } catch (Exception $e) {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('profile.error.order_search_error',
                    ['%error%' => $e->getMessage()], 'profile')
            ]);
        }
    }

    #[Route('/test-shopify-connection', name: 'app_test_shopify_connection', methods: ['POST'])]
    public function testShopifyConnection(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Get data from JSON request body
        $data = json_decode($request->getContent(), true);
        $url = $data['url'] ?? null;
        $token = $data['token'] ?? null;

        // Find existing credentials for this service and user
        $existingCredentials = $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => 'shopify'
        ]);

        // Existierende Credentials für diesen Benutzer und Service finden

        // URL ist Pflichtfeld, aber wenn keine URL angegeben wurde und gespeicherte Credentials existieren,
        // können wir die URL von dort nehmen
        if (!$url && $existingCredentials) {
            $params = $existingCredentials->getAdditionalParams();
            if (isset($params['url']) && !empty($params['url'])) {
                $url = $params['url'];
            }
        }

        if (!$url) {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('profile.shopify_test_missing_params', [], 'profile')
            ]);
        }

        // Credentials für den Test vorbereiten
        $credential = new ApiCredential();

        // Wenn der Token leer ist und gespeicherte Credentials existieren, verwende den gespeicherten Token
        if (empty($token) && $existingCredentials) {
            $token = $existingCredentials->getPassword();

            if (empty($token)) {
                return $this->json([
                    'success' => false,
                    'message' => $this->translator->trans('profile.shopify_test_missing_params', [], 'profile')
                ]);
            }

            // Username von existierenden Credentials übernehmen
            $credential->setUsername($existingCredentials->getUsername());
        } else {
            if (empty($token)) {
                // Wenn kein Token eingegeben wurde und keine gespeicherten Credentials existieren
                return $this->json([
                    'success' => false,
                    'message' => $this->translator->trans('profile.shopify_test_missing_params', [], 'profile')
                ]);
            }
        }

        // Bei Shopify ist der Token das Passwort
        $credential->setPassword($token);

        // URL in die additionalParams setzen
        $credential->setAdditionalParams([
            'url' => $url,
            'token' => $token  // Token auch in additionalParams, falls ShopifyService es von dort erwartet
        ]);

        // Initialize the API service with this credential
        $result = $this->shopifyApiService->initialize($credential);

        if (!$result) {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('profile.shopify_test_init_failed', [], 'profile')
            ]);
        }

        // Test the connection
        $connectionTest = $this->shopifyApiService->testConnection();

        if ($connectionTest) {
            return $this->json([
                'success' => true,
                'message' => $this->translator->trans('profile.shopify_test_success', [], 'profile')
            ]);
        } else {
            return $this->json([
                'success' => false,
                'message' => $this->translator->trans('profile.shopify_test_failed', [], 'profile')
            ]);
        }
    }

    #[Route('/onboarding-request', name: 'app_onboarding_request', methods: ['POST'])]
    public function onboardingRequest(
        Request $request,
        MailerInterface $mailer,
        TranslatorInterface $translator
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        // Verify CSRF token
        $submittedToken = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('onboarding_request', $submittedToken)) {
            $this->addFlash('error', $translator->trans('onboarding.form.error.invalid_token', [], 'onboarding'));
            return $this->redirectToRoute('app_api_credentials');
        }

        // Only allow demo accounts to submit this form
        if (!$user->isDemoAccount()) {
            $this->addFlash('error', $translator->trans('onboarding.form.error.not_demo_account', [], 'onboarding'));
            return $this->redirectToRoute('app_api_credentials');
        }

        // Get form data
        $channels = $request->request->all('channels') ?? [];
        $channelOther = $request->request->get('channel_other', '');
        $crms = $request->request->all('crms') ?? [];
        $crmOther = $request->request->get('crm_other', '');
        $monthlyProducts = $request->request->get('monthly_products', '');
        $contactEmail = $request->request->get('email', '');

        // Validate required fields
        if (empty($channels)) {
            $this->addFlash('error', $translator->trans('onboarding.form.error.channels_required', [], 'onboarding'));
            return $this->redirectToRoute('app_api_credentials');
        }

        // CRM validation is currently disabled as the CRM section is hidden in the template
        // if (empty($crms)) {
        //     $this->addFlash('error', $translator->trans('onboarding.form.error.crms_required', [], 'onboarding'));
        //     return $this->redirectToRoute('app_api_credentials');
        // }

        // Validate email
        if (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            $this->addFlash('error', $translator->trans('onboarding.form.error.invalid_email', [], 'onboarding'));
            return $this->redirectToRoute('app_api_credentials');
        }

        // Get the current locale
        $locale = $request->getLocale();

        try {
            // Send email to info@example.com with locale-specific templates
            $templateLocale = $locale;
            $htmlTemplate = sprintf('email/onboarding_request.%s.html.twig', $templateLocale);
            $txtTemplate = sprintf('email/onboarding_request.%s.txt.twig', $templateLocale);

            // Check if templates exist, fallback to German if not
            if (!$this->container->get('twig')->getLoader()->exists($htmlTemplate)) {
                $templateLocale = 'de';
                $htmlTemplate = sprintf('email/onboarding_request.%s.html.twig', $templateLocale);
                $txtTemplate = sprintf('email/onboarding_request.%s.txt.twig', $templateLocale);
            }

            $emailMessage = (new TemplatedEmail())
                ->from(new Address($contactEmail, $user->getCompanyName()))
                ->to(new Address('info@example.com', 'SHOP2LASER Team'))
                ->subject($translator->trans('onboarding.email.subject', [], 'onboarding', $locale))
                ->htmlTemplate($htmlTemplate)
                ->textTemplate($txtTemplate)
                ->context([
                    'user' => $user,
                    'channels' => $channels,
                    'channelOther' => $channelOther,
                    'crms' => $crms,
                    'crmOther' => $crmOther,
                    'monthlyProducts' => $monthlyProducts,
                    'contactEmail' => $contactEmail,
                    'locale' => $locale
                ]);

            $mailer->send($emailMessage);

            // Send confirmation email to customer
            $confirmationEmail = (new TemplatedEmail())
                ->from(new Address('info@example.com', 'SHOP2LASER Team'))
                ->to(new Address($contactEmail, $user->getCompanyName()))
                ->subject($locale === 'de' ? 'Ihre Onboarding-Anfrage wurde erhalten' : 'Your Onboarding Request Received')
                ->htmlTemplate($locale === 'de' ? 'email/onboarding_confirmation.de.html.twig' : 'email/onboarding_confirmation.en.html.twig')
                ->textTemplate($locale === 'de' ? 'email/onboarding_confirmation.de.txt.twig' : 'email/onboarding_confirmation.en.txt.twig')
                ->context([
                    'user' => $user,
                    'locale' => $locale
                ]);

            $mailer->send($confirmationEmail);

            $this->addFlash('success', $translator->trans('onboarding.form.success', [], 'onboarding'));
        } catch (Exception $e) {
            $this->addFlash('error', $translator->trans('onboarding.form.error.send_failed', [], 'onboarding'));
        }

        return $this->redirectToRoute('app_api_credentials');
    }

    #[Route('', name: 'app_api_credentials')]
    #[RequiresFeatureAccess('api_credentials')]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Get all API services for display
        $allServices = ApiServices::getAll();

        // Get only the services the user has access to
        $availableServices = $this->apiAccessService->getAvailableServicesForUser($user);

        // Bestehende Zugangsdaten des Benutzers laden
        $userCredentials = [];
        foreach ($this->apiCredentialRepository->findBy(['user' => $user]) as $credential) {
            $userCredentials[$credential->getService()] = $credential;
        }

        if ($request->isMethod('POST')) {
            $service = $request->request->get('service');

            // Only allow saving credentials if the user has access to this service
            if (isset($availableServices[$service])) {
                $credential = $userCredentials[$service] ?? new ApiCredential();
                $credential->setUser($user);
                $credential->setService($service);

                // Felder basierend auf der Dienstkonfiguration verarbeiten
                // Special handling for Shopify - use URL as username if username is hidden
                $isShopify = ($service === 'shopify');
                $urlValue = null;

                foreach ($allServices[$service]['fields'] as $fieldName => $fieldConfig) {
                    $value = $request->request->get("{$service}_{$fieldName}");

                    if ($fieldName === 'url' && $isShopify) {
                        $urlValue = $value; // Store URL for later use as username
                    }

                    if ($fieldName === 'password' || $fieldConfig['type'] === 'password') {
                        // Nur speichern, wenn ein Wert eingegeben wurde
                        if (!empty($value)) {
                            $credential->setPassword($value);
                        }
                    } elseif ($fieldName === 'username') {
                        // For Shopify with hidden username, use URL instead
                        if ($isShopify && $fieldConfig['type'] === 'hidden' && $urlValue) {
                            $credential->setUsername($urlValue);
                        } else {
                            $credential->setUsername($value);
                        }
                    } else {
                        // Zusätzliche Parameter speichern
                        $params = $credential->getAdditionalParams() ?? [];
                        $params[$fieldName] = $value;
                        $credential->setAdditionalParams($params);
                    }
                }

                // Set Shopify username if not already set
                if ($isShopify && $urlValue && !$credential->getUsername()) {
                    $credential->setUsername($urlValue);
                }

                if (!$credential->getUuid()) {
                    $credential->setCtime(new DateTime());
                }
                $credential->setMtime(new DateTime());

                $entityManager->persist($credential);
                $entityManager->flush();

                $this->addFlash('success', $this->translator->trans('profile.api_credentials_updated', [], 'profile'));
            } else {
                $this->addFlash('error', $this->translator->trans('profile.api_access_denied', [], 'profile'));
            }

            return $this->redirectToRoute('app_api_credentials');
        }

        return $this->render('profile/api_credentials.html.twig', [
            'user' => $user,
            'allServices' => $allServices, // All services for display
            'availableServices' => $availableServices, // Services the user has access to
            'userCredentials' => $userCredentials,
            'apiAccessService' => $this->apiAccessService, // For access checks in template
        ]);
    }
}
