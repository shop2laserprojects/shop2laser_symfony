<?php

namespace App\Controller;

use App\Attribute\RequiresFeatureAccess;
use App\Config\FileTransferTypes;
use App\Entity\FileTransferCredential;
use App\Entity\User;
use App\Form\FileTransferCredentialType;
use App\Repository\FileTransferCredentialRepository;
use App\Service\FtpsExportService;
use App\Service\WebDavExportService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/file-transfer-credentials')]
#[IsGranted('ROLE_USER')]
class FileTransferCredentialsController extends AbstractController
{
    public function __construct(
        private FileTransferCredentialRepository $fileTransferCredentialRepository,
        private FtpsExportService $ftpsExportService,
        private WebDavExportService $webDavExportService,
        private TranslatorInterface $translator,
        private LoggerInterface $logger
    ) {
    }

    #[Route('', name: 'app_file_transfer_credentials')]
    #[RequiresFeatureAccess('file_transfer_credentials')]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Bestehende Zugangsdaten des Benutzers laden
        $credentials = $this->fileTransferCredentialRepository->findBy(['user' => $user]);
        $existingCredential = !empty($credentials) ? $credentials[0] : null;

        // Credential-Objekt für das Formular
        $credential = $existingCredential ?? new FileTransferCredential();
        if (!$credential->getUser()) {
            $credential->setUser($user);
        }

        // Formular erstellen
        $form = $this->createForm(FileTransferCredentialType::class, $credential);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // UUID und Zeitstempel setzen
            if (!$credential->getUuid()) {
                $credential->setUuid(bin2hex(random_bytes(16)));
                $credential->setCtime(new DateTime());
            }
            $credential->setMtime(new DateTime());

            // Speichern
            $entityManager->persist($credential);
            $entityManager->flush();

            $this->addFlash('success',
                $this->translator->trans('profile.file_transfer_credentials_saved', [], 'profile'));

            if ($request->headers->get('X-Requested-With') === 'XMLHttpRequest') {
                // Für AJAX/Turbo-Anfragen, gib die Seite zurück ohne Redirect
                // Füge einen Test-Button hinzu, wenn Zugangsdaten vorhanden sind
                $testButton = null;
                if ($existingCredential) {
                    $testButton = [
                        'url' => $this->generateUrl('app_file_transfer_credentials_test',
                            ['uuid' => $existingCredential->getUuid()]),
                        'label' => $this->translator->trans('profile.test_connection', [], 'profile')
                    ];
                }

                return $this->render('profile/file_transfer_credentials.html.twig', [
                    'user' => $user,
                    'form' => $form->createView(),
                    'availableTypes' => FileTransferTypes::getAvailableTypes(),
                    'testButton' => $testButton,
                ]);
            }

            return $this->redirectToRoute('app_file_transfer_credentials');
        } elseif ($form->isSubmitted()) {
            $this->addFlash('danger',
                $this->translator->trans('profile.file_transfer_credentials_error', [], 'profile'));
        }

        // Füge einen Test-Button hinzu, wenn Zugangsdaten vorhanden sind
        $testButton = null;
        if ($existingCredential) {
            $testButton = [
                'url' => $this->generateUrl('app_file_transfer_credentials_test',
                    ['uuid' => $existingCredential->getUuid()]),
                'label' => $this->translator->trans('profile.test_connection', [], 'profile')
            ];
        }

        return $this->render('profile/file_transfer_credentials.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
            'availableTypes' => FileTransferTypes::getAvailableTypes(),
            'testButton' => $testButton,
        ]);
    }

    #[Route('/fields/{type}', name: 'app_file_transfer_credentials_fields', options: ['expose' => true])]
    public function getFileTransferCredentialFields(string $type): Response
    {
        $typeConfig = FileTransferTypes::getType($type);

        if (!$typeConfig) {
            return $this->json(['error' => $this->translator->trans('profile.error.invalid_type', [], 'profile')],
                Response::HTTP_BAD_REQUEST);
        }

        return $this->json([
            'type' => $type,
            'fields' => $typeConfig['fields']
        ]);
    }

    #[Route('/{uuid}/edit', name: 'app_file_transfer_credentials_edit')]
    #[RequiresFeatureAccess('file_transfer_credentials')]
    public function edit(Request $request, EntityManagerInterface $entityManager, string $uuid): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Zugangsdaten laden
        $credential = $this->fileTransferCredentialRepository->findOneBy(['uuid' => $uuid, 'user' => $user]);

        if (!$credential) {
            throw $this->createNotFoundException($this->translator->trans('profile.error.credentials_not_found', [],
                'profile'));
        }

        // Formular erstellen
        $form = $this->createForm(FileTransferCredentialType::class, $credential);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $credential->setMtime(new DateTime());

            // Speichern
            $entityManager->flush();

            $this->addFlash('success',
                $this->translator->trans('profile.file_transfer_credentials_updated', [], 'profile'));

            if ($request->headers->get('X-Requested-With') === 'XMLHttpRequest') {
                // Für AJAX/Turbo-Anfragen, gib die Seite zurück ohne Redirect
                return $this->render('profile/file_transfer_credentials.html.twig', [
                    'user' => $user,
                    'credential' => $credential,
                    'form' => $form->createView(),
                    'availableTypes' => FileTransferTypes::getAvailableTypes(),
                ]);
            }

            return $this->redirectToRoute('app_file_transfer_credentials');
        }

        return $this->render('profile/file_transfer_credentials.html.twig', [
            'user' => $user,
            'credential' => $credential,
            'form' => $form->createView(),
            'availableTypes' => FileTransferTypes::getAvailableTypes(),
        ]);
    }

    #[Route('/{uuid}/delete', name: 'app_file_transfer_credentials_delete', methods: ['POST'])]
    #[RequiresFeatureAccess('file_transfer_credentials')]
    public function delete(Request $request, EntityManagerInterface $entityManager, string $uuid): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Zugangsdaten laden
        $credential = $this->fileTransferCredentialRepository->findOneBy(['uuid' => $uuid, 'user' => $user]);

        if (!$credential) {
            throw $this->createNotFoundException($this->translator->trans('profile.error.credentials_not_found', [],
                'profile'));
        }

        if ($this->isCsrfTokenValid('delete' . $credential->getUuid(), $request->request->get('_token'))) {
            $entityManager->remove($credential);
            $entityManager->flush();

            $this->addFlash('success',
                $this->translator->trans('profile.file_transfer_credentials_deleted', [], 'profile'));

            if ($request->headers->get('X-Requested-With') === 'XMLHttpRequest') {
                // Für AJAX/Turbo-Anfragen, gib die Seite zurück ohne Redirect
                return $this->render('profile/file_transfer_credentials.html.twig', [
                    'user' => $user,
                    'form' => $this->createForm(FileTransferCredentialType::class,
                        new FileTransferCredential())->createView(),
                    'availableTypes' => FileTransferTypes::getAvailableTypes(),
                    'testButton' => null,
                ]);
            }
        }

        return $this->redirectToRoute('app_file_transfer_credentials');
    }

    #[Route('/{uuid}/test', name: 'app_file_transfer_credentials_test', methods: ['GET', 'POST'])]
    public function test(Request $request, string $uuid): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Zugangsdaten laden
        $credential = $this->fileTransferCredentialRepository->findOneBy(['uuid' => $uuid, 'user' => $user]);

        if (!$credential) {
            throw $this->createNotFoundException('Zugangsdaten nicht gefunden.');
        }

        // Wenn es ein POST-Request ist, verwende die Formulardaten für den Test
        if ($request->isMethod('POST')) {
            $data = json_decode($request->getContent(), true);

            if (isset($data['server'])) {
                $credential->setServer($data['server']);
            }

            if (isset($data['username'])) {
                $credential->setUsername($data['username']);
            }

            if (isset($data['password']) && !empty($data['password'])) {
                $credential->setPassword($data['password']);
            }

            if (isset($data['basePath'])) {
                $credential->setBasePath($data['basePath']);
            }

            if (isset($data['type'])) {
                $credential->setType($data['type']);
            }
        }

        $credentialType = strtolower($credential->getType());
        $message = '';

        $success = false;

        try {
            if ($credentialType === FileTransferTypes::FTPS) {
                $success = $this->ftpsExportService->testConnection($credential);
            } elseif ($credentialType === FileTransferTypes::WEBDAV) {
                $success = $this->webDavExportService->testConnection($credential);
            }

            if ($success) {
                $message .= $this->translator->trans('profile.connection_successful', [], 'profile');
            } else {
                $message .= $this->translator->trans('profile.connection_failed', [], 'profile');

                // Füge Hinweis zu Sonderzeichen hinzu, wenn die Verbindung fehlschlägt
                if ($credentialType === FileTransferTypes::WEBDAV) {
                    $message .= '. ' . $this->translator->trans('profile.check_special_characters', [], 'profile');
                }
            }
        } catch (Exception $e) {
            $success = false;
            $message .= $this->translator->trans('profile.connection_failed', [], 'profile');
            // Log the exception for debugging, but don't expose it to the user
            $this->logger->error('File transfer connection test failed: ' . $e->getMessage());
        }

        $response = [
            'success' => $success,
            'message' => $message,
        ];

        return $this->json($response);
    }
}
