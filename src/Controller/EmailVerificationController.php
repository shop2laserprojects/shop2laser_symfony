<?php

namespace App\Controller;

use App\Entity\EmailVerificationToken;
use App\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class EmailVerificationController extends AbstractController
{
    private TranslatorInterface $translator;
    private MailerInterface $mailer;

    public function __construct(TranslatorInterface $translator, MailerInterface $mailer)
    {
        $this->translator = $translator;
        $this->mailer = $mailer;
    }

    #[Route('/verify-email/{token}', name: 'app_verify_email')]
    public function verifyEmail(
        string $token,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
        Request $request
    ): Response {
        $repository = $entityManager->getRepository(EmailVerificationToken::class);
        $verificationToken = $entityManager->createQuery(
            'SELECT t FROM App\Entity\EmailVerificationToken t WHERE t.token = :token'
        )
            ->setParameter('token', $token)
            ->getOneOrNullResult();

        if (!$verificationToken) {
            $this->addFlash('danger',
                $this->translator->trans('security.email_verification.error.token_not_found', [], 'security'));
            return $this->redirectToRoute('app_login');
        }

        if ($verificationToken->isExpired()) {
            // Store the user's email in session for the resend form
            $user = $verificationToken->getUser();
            $request->getSession()->set('resend_verification_email', $user->getEmailAddress());

            $entityManager->remove($verificationToken);
            $entityManager->flush();

            $this->addFlash('danger',
                $this->translator->trans('security.email_verification.error.token_expired', [], 'security'));
            return $this->redirectToRoute('app_login');
        }

        $user = $verificationToken->getUser();
        $user->setIsVerified(true);

        $entityManager->remove($verificationToken);
        $entityManager->flush();

        // Send welcome email after successful account activation
        $this->sendWelcomeEmail($user, $request->getLocale());

        $this->addFlash('success', $this->translator->trans('security.email_verification.success', [], 'security'));

        return $this->redirectToRoute('app_login');
    }

    #[Route('/resend-verification', name: 'app_resend_verification', methods: ['GET', 'POST'])]
    public function resendVerification(
        Request $request,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer,
        TranslatorInterface $translator
    ): Response {
        if ($request->isMethod('POST')) {
            $email = $request->request->get('email');

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addFlash('danger',
                    $this->translator->trans('security.email_verification.resend.error.invalid_email', [], 'security'));
                return $this->redirectToRoute('app_resend_verification');
            }

            $user = $entityManager->getRepository(User::class)->findOneBy(['emailAddress' => $email]);

            if (!$user) {
                $this->addFlash('danger',
                    $this->translator->trans('security.email_verification.resend.error.user_not_found', [],
                        'security'));
                return $this->redirectToRoute('app_resend_verification');
            }

            if ($user->isVerified()) {
                $this->addFlash('info',
                    $this->translator->trans('security.email_verification.resend.error.already_verified', [],
                        'security'));
                return $this->redirectToRoute('app_login');
            }

            // Remove any existing verification tokens for this user
            $existingTokens = $entityManager->getRepository(EmailVerificationToken::class)
                ->findBy(['user' => $user]);
            foreach ($existingTokens as $existingToken) {
                $entityManager->remove($existingToken);
            }

            // Create new verification token
            $verificationToken = new EmailVerificationToken();
            $verificationToken->setUser($user);
            $verificationToken->setToken(bin2hex(random_bytes(32)));
            $verificationToken->setExpiresAt(new DateTime('+24 hours'));

            $entityManager->persist($verificationToken);
            $entityManager->flush();

            // Generate verification URL
            $verificationUrl = $this->generateUrl(
                'app_verify_email',
                ['token' => $verificationToken->getToken()],
                UrlGeneratorInterface::ABSOLUTE_URL
            );

            // Get the current locale
            $locale = $request->getLocale();

            $emailMessage = (new TemplatedEmail())
                ->from(new Address('info@example.com',
                    $translator->trans('security.register.email.sender_name', [], 'security', $locale)))
                ->to(new Address($email))
                ->subject($translator->trans('security.register.email.subject', [], 'security', $locale))
                ->htmlTemplate('email/register_email.' . $locale . '.html.twig')
                ->textTemplate('email/register_email.' . $locale . '.txt.twig')
                ->context([
                    'user' => $user,
                    'registrationDate' => new DateTime(),
                    'verificationUrl' => $verificationUrl,
                    'locale' => $locale
                ]);

            $mailer->send($emailMessage);

            $this->addFlash('success',
                $this->translator->trans('security.email_verification.resend.success', [], 'security'));
            return $this->redirectToRoute('app_login');
        }

        // Get the email from session (multiple sources) and then clear them
        $prefilledEmail = $request->getSession()->get('resend_verification_email')
            ?? $request->getSession()->get('registration_email')
            ?? $request->getSession()->get('unverified_login_email');

        $request->getSession()->remove('resend_verification_email');
        $request->getSession()->remove('registration_email');
        $request->getSession()->remove('unverified_login_email');

        return $this->render('security/resend_verification.html.twig', [
            'prefilledEmail' => $prefilledEmail
        ]);
    }

    private function sendWelcomeEmail(User $user, string $locale): void
    {
        try {
            $emailMessage = (new TemplatedEmail())
                ->from(new Address('info@example.com',
                    $this->translator->trans('security.register.welcome.sender_name', [], 'security', $locale)))
                ->to(new Address($user->getEmailAddress()))
                ->subject($this->translator->trans('security.register.welcome.subject', [], 'security', $locale))
                ->htmlTemplate("email/welcome.{$locale}.html.twig")
                ->textTemplate("email/welcome.{$locale}.txt.twig")
                ->context([
                    'user' => $user,
                    'locale' => $locale
                ]);

            $this->mailer->send($emailMessage);
        } catch (\Exception $e) {
            // Log the error but don't fail the account activation process
            // You might want to add proper logging here
        }
    }
}
