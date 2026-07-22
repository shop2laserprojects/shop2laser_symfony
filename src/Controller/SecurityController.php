<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\GeoLocationService;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/profile/security')]
#[IsGranted('ROLE_USER')]
class SecurityController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TotpAuthenticatorInterface $totpAuthenticator,
        private TranslatorInterface $translator,
        private GeoLocationService $geoLocationService
    ) {
    }

    #[Route('/setup-2fa', name: 'app_profile_security_setup_2fa')]
    public function setup2FA(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($user->isTwoFactorEnabled()) {
            $this->addFlash('info', $this->translator->trans('security.2fa.already_enabled', [], 'security'));
            return $this->redirectToRoute('app_profile_index');
        }

        if ($request->isMethod('POST')) {
            $totpCode = $request->request->get('totp_code');

            if (!$totpCode) {
                $this->addFlash('danger', $this->translator->trans('security.2fa.code_required', [], 'security'));
                return $this->redirectToRoute('app_profile_security_setup_2fa');
            }

            // Verify the TOTP code
            if ($this->totpAuthenticator->checkCode($user, $totpCode)) {
                // Enable 2FA
                $user->setTwoFactorEnabled(true);

                // Generate backup codes
                $backupCodesData = $this->generateBackupCodes();
                $user->setBackupCodes($backupCodesData['hashed']);

                $this->entityManager->flush();

                $this->addFlash('success',
                    $this->translator->trans('security.2fa.enabled_successfully', [], 'security'));

                return $this->render('security/2fa_backup_codes.html.twig', [
                    'backup_codes' => $backupCodesData['plain'],
                    'user' => $user
                ]);
            } else {
                $this->addFlash('danger', $this->translator->trans('security.2fa.invalid_code', [], 'security'));
                // Stay on the same page to show the error message
                // Fall through to re-render the form with error message
            }
        }

        // Generate TOTP secret if not exists
        if (!$user->getTotpSecret()) {
            $secret = $this->totpAuthenticator->generateSecret();
            $user->setTotpSecret($secret);
            $this->entityManager->flush();
        }

        // Generate QR code URL
        $qrCodeUrl = $this->totpAuthenticator->getQRContent($user);

        // Generate QR code image using Builder
        $builder = new Builder(
            writer: new PngWriter(),
            writerOptions: [],
            validateResult: false,
            data: $qrCodeUrl,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 200,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin
        );

        $result = $builder->build();
        $qrCodeDataUri = $result->getDataUri();

        return $this->render('security/setup_2fa.html.twig', [
            'qr_code_url' => $qrCodeUrl,
            'qr_code_data_uri' => $qrCodeDataUri,
            'secret' => $user->getTotpSecret(),
            'user' => $user
        ]);
    }

    #[Route('/disable-2fa', name: 'app_profile_security_disable_2fa')]
    public function disable2FA(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$user->isTwoFactorEnabled()) {
            $this->addFlash('info', $this->translator->trans('security.2fa.not_enabled', [], 'security'));
            return $this->redirectToRoute('app_profile_index');
        }

        if ($request->isMethod('POST')) {
            // Check CSRF token
            if (!$this->isCsrfTokenValid('disable_2fa', $request->request->get('_token'))) {
                $this->addFlash('danger', 'Invalid CSRF token.');
                return $this->render('security/disable_2fa.html.twig', ['user' => $user]);
            }

            $password = $request->request->get('password');
            $method = $request->request->get('method', 'totp');

            if (!$password) {
                $this->addFlash('danger',
                    $this->translator->trans('security.2fa.disable_credentials_required', [], 'security'));
                return $this->render('security/disable_2fa.html.twig', ['user' => $user]);
            }

            // Verify password first
            if (!password_verify($password, $user->getPassword())) {
                $this->addFlash('danger', 'Invalid password.');
                return $this->render('security/disable_2fa.html.twig', ['user' => $user]);
            }

            $verified = false;

            // Verify based on selected method
            switch ($method) {
                case 'totp':
                    $totpCode = $request->request->get('totp_code');
                    if ($totpCode && $this->totpAuthenticator->checkCode($user, $totpCode)) {
                        $verified = true;
                    }
                    break;

                case 'backup':
                    $backupCode = $request->request->get('backup_code');
                    if ($backupCode && $this->verifyBackupCode($user, $backupCode)) {
                        $verified = true;
                    }
                    break;

                case 'webauthn':
                    $webauthnVerified = $request->request->get('webauthn_verified');
                    if ($webauthnVerified === 'true') {
                        $verified = true;
                    }
                    break;
            }

            if ($verified) {
                // Disable 2FA
                $user->setTwoFactorEnabled(false);
                $user->setTotpSecret(null);
                $user->setBackupCodes(null);

                $this->entityManager->flush();

                $this->addFlash('success',
                    $this->translator->trans('security.2fa.disabled_successfully', [], 'security'));
                return $this->redirectToRoute('app_profile_index');
            } else {
                $this->addFlash('danger', $this->translator->trans('security.2fa.invalid_code', [], 'security'));
                return $this->render('security/disable_2fa.html.twig', ['user' => $user]);
            }
        }

        return $this->render('security/disable_2fa.html.twig', [
            'user' => $user
        ]);
    }

    private function verifyBackupCode(User $user, string $code): bool
    {
        $backupCodes = $user->getBackupCodes();
        if (!$backupCodes) {
            return false;
        }

        foreach ($backupCodes as $index => $hashedCode) {
            if (password_verify($code, $hashedCode)) {
                // Remove used backup code
                unset($backupCodes[$index]);
                $user->setBackupCodes(array_values($backupCodes));
                $this->entityManager->flush();
                return true;
            }
        }

        return false;
    }

    #[Route('/setup-totp', name: 'app_profile_security_setup_totp')]
    public function setupTOTP(): Response
    {
        return $this->redirectToRoute('app_profile_security_setup_2fa');
    }

    #[Route('/disable-totp', name: 'app_profile_security_disable_totp')]
    public function disableTOTP(): Response
    {
        return $this->redirectToRoute('app_profile_security_disable_2fa');
    }


    #[Route('/passkeys', name: 'app_profile_security_passkeys')]
    public function managePasskeys(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $passkeys = $user->getAuthenticationMethods()->filter(function ($method) {
            return $method->getType() === 'passkey';
        });

        return $this->render('security/manage_passkeys.html.twig', [
            'passkeys' => $passkeys,
            'user' => $user
        ]);
    }

    #[Route('/hardware-tokens', name: 'app_profile_security_hardware_tokens')]
    public function manageHardwareTokens(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $hardwareTokens = $user->getAuthenticationMethods()->filter(function ($method) {
            return $method->getType() === 'hardware_token';
        });

        return $this->render('security/manage_hardware_tokens.html.twig', [
            'hardware_tokens' => $hardwareTokens,
            'user' => $user
        ]);
    }


    #[Route('/backup-codes/regenerate', name: 'app_profile_security_regenerate_backup_codes')]
    public function regenerateBackupCodes(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if (!$user->isTwoFactorEnabled()) {
            $this->addFlash('danger', $this->translator->trans('security.2fa.not_enabled', [], 'security'));
            return $this->redirectToRoute('app_profile_index');
        }

        if ($request->isMethod('POST')) {
            $totpCode = $request->request->get('totp_code');

            if (!$totpCode) {
                $this->addFlash('danger', $this->translator->trans('security.2fa.code_required', [], 'security'));
                return $this->redirectToRoute('app_profile_security_regenerate_backup_codes');
            }

            if ($this->totpAuthenticator->checkCode($user, $totpCode)) {
                $backupCodesData = $this->generateBackupCodes();
                $user->setBackupCodes($backupCodesData['hashed']);
                $this->entityManager->flush();

                $this->addFlash('success',
                    $this->translator->trans('security.2fa.backup_codes.regenerated', [], 'security'));

                return $this->render('security/2fa_backup_codes.html.twig', [
                    'backup_codes' => $backupCodesData['plain'],
                    'user' => $user
                ]);
            } else {
                $this->addFlash('danger', $this->translator->trans('security.2fa.invalid_code', [], 'security'));
            }
        }

        return $this->render('security/regenerate_backup_codes.html.twig', [
            'user' => $user
        ]);
    }

    private function generateBackupCodes(): array
    {
        $plainCodes = [];
        $hashedCodes = [];

        for ($i = 0; $i < 10; $i++) {
            $plainCode = strtoupper(bin2hex(random_bytes(4)));
            $plainCodes[] = $plainCode;
            $hashedCodes[] = password_hash($plainCode, PASSWORD_DEFAULT);
        }

        // Store hashed codes in database, return plain codes for display
        return ['plain' => $plainCodes, 'hashed' => $hashedCodes];
    }
}
