<?php

namespace App\Controller;

use App\Entity\PasswordResetToken;
use App\Entity\User;
use App\Service\PasswordResetService;
use App\Service\PasswordValidatorService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class PasswordResetController extends AbstractController
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    #[Route('/password-reset/request', name: 'app_password_reset_request')]
    public function requestReset(
        Request $request,
        PasswordResetService $resetService,
        EntityManagerInterface $em,
        RateLimiterFactory $passwordResetIpLimiter,
        RateLimiterFactory $passwordResetEmailLimiter,
        RateLimiterFactory $passwordResetGlobalLimiter,
        LoggerInterface $logger
    ): Response {
        // Check honeypot field (anti-bot protection)
        $honeypot = $request->request->get('website', '');
        if (!empty($honeypot)) {
            // Bot detected - silently redirect
            $logger->warning('Honeypot triggered on password reset', [
                'ip' => $request->getClientIp(),
                'honeypot_value' => $honeypot
            ]);
            return $this->redirectToRoute('app_password_reset_request');
        }

        if ($request->isMethod('POST')) {
            $email = trim($request->request->get('email', ''));

            // Validate email format
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addFlash('danger',
                    $this->translator->trans('security.flash.invalid_email_format', [], 'security'));
                return $this->redirectToRoute('app_password_reset_request');
            }

            // Check Symfony's rate limiters
            $ipLimiter = $passwordResetIpLimiter->create($request->getClientIp());
            $emailLimiter = $passwordResetEmailLimiter->create($email);
            $globalLimiter = $passwordResetGlobalLimiter->create('global');

            if (!$ipLimiter->consume()->isAccepted() ||
                !$emailLimiter->consume()->isAccepted() ||
                !$globalLimiter->consume()->isAccepted()) {
                $this->addFlash('danger',
                    $this->translator->trans('security.flash.password_reset_rate_limited', [], 'security'));
                return $this->redirectToRoute('app_password_reset_request');
            }

            // Log the password reset attempt
            $logger->info('Password reset requested', [
                'email' => $email,
                'ip' => $request->getClientIp()
            ]);

            $user = $em->getRepository(User::class)->findOneBy(['emailAddress' => $email]);

            // Only send email if user exists, but always show the same success message
            if ($user) {
                $resetService->createAndSendToken($user);
            }

            // Always show the same message for security reasons (no information disclosure)
            $this->addFlash('success',
                $this->translator->trans('security.flash.password_reset_email_sent_secure', [], 'security'));

            return $this->redirectToRoute('app_password_reset_request');
        }

        return $this->render('security/password_reset_request.html.twig');
    }

    #[Route('/password-reset/confirm/{token}', name: 'app_password_reset_confirm')]
    public function confirmReset(
        string $token,
        Request $request,
        EntityManagerInterface $em,
        PasswordResetService $resetService,
        PasswordValidatorService $passwordValidator
    ): Response {
        $resetToken = $em->getRepository(PasswordResetToken::class)->findOneBy(['token' => $token]);
        if (!$resetToken || $resetToken->isExpired()) {
            $this->addFlash('danger', $this->translator->trans('security.flash.invalid_token', [], 'security'));
            return $this->redirectToRoute('app_password_reset_request');
        }

        if ($request->isMethod('POST')) {
            $newPassword = $request->request->get('newPassword');

            // Validate password
            $passwordValidation = $passwordValidator->validatePassword($newPassword);
            if (!$passwordValidation['valid']) {
                foreach ($passwordValidation['errors'] as $error) {
                    $this->addFlash('danger', $this->translator->trans($error, [], 'security'));
                }
                return $this->render('security/password_reset_confirm.html.twig', [
                    'token' => $token,
                ]);
            }

            $resetService->updatePassword($resetToken->getUser(), $newPassword);

            $em->remove($resetToken);
            $em->flush();

            $this->addFlash('success', $this->translator->trans('security.flash.password_updated', [], 'security'));
            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/password_reset_confirm.html.twig', [
            'token' => $token,
        ]);
    }
}
