<?php

namespace App\Controller;

use App\Entity\EmailChangeRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class EmailChangeController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private MailerInterface $mailer,
        private TranslatorInterface $translator
    ) {
    }

    #[Route('/profile/change-email', name: 'app_profile_change_email', methods: ['GET', 'POST'])]
    public function changeEmail(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            $newEmail = $request->request->get('new_email');
            $password = $request->request->get('password');

            // Validate inputs
            if (empty($newEmail) || empty($password)) {
                $this->addFlash('error', $this->translator->trans('profile.email_change.missing_fields', [], 'profile'));
                return $this->redirectToRoute('app_profile_change_email');
            }

            // Validate email format
            if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $this->addFlash('error', $this->translator->trans('profile.email_change.invalid_email', [], 'profile'));
                return $this->redirectToRoute('app_profile_change_email');
            }

            // Check if email is the same
            if ($newEmail === $user->getEmailAddress()) {
                $this->addFlash('error', $this->translator->trans('profile.email_change.same_email', [], 'profile'));
                return $this->redirectToRoute('app_profile_change_email');
            }

            // Verify password
            if (!$this->passwordHasher->isPasswordValid($user, $password)) {
                $this->addFlash('error', $this->translator->trans('profile.email_change.invalid_password', [], 'profile'));
                return $this->redirectToRoute('app_profile_change_email');
            }

            // Check if email already exists
            $existingUser = $this->entityManager->getRepository(User::class)
                ->findOneBy(['emailAddress' => $newEmail]);
            if ($existingUser) {
                $this->addFlash('error', $this->translator->trans('profile.email_change.email_exists', [], 'profile'));
                return $this->redirectToRoute('app_profile_change_email');
            }

            // Cancel any existing email change requests
            $existingRequests = $this->entityManager->getRepository(EmailChangeRequest::class)
                ->findBy(['user' => $user]);
            foreach ($existingRequests as $existingRequest) {
                $this->entityManager->remove($existingRequest);
            }

            // Create new email change request
            $emailChangeRequest = new EmailChangeRequest();
            $emailChangeRequest->setUser($user);
            $emailChangeRequest->setOldEmail($user->getEmailAddress());
            $emailChangeRequest->setNewEmail($newEmail);

            $this->entityManager->persist($emailChangeRequest);
            $this->entityManager->flush();

            // Send confirmation emails
            $this->sendConfirmationEmails($emailChangeRequest);

            $this->addFlash('success', $this->translator->trans('profile.email_change.confirmation_sent', [], 'profile'));
            return $this->redirectToRoute('app_profile_index');
        }

        return $this->render('profile/change_email.html.twig');
    }

    #[Route('/email-change/confirm/{token}/{type}', name: 'app_email_change_confirm', methods: ['GET'])]
    public function confirmEmailChange(string $token, string $type): Response
    {
        $emailChangeRequest = $this->entityManager->getRepository(EmailChangeRequest::class)
            ->findOneBy(['token' => $token]);

        if (!$emailChangeRequest || $emailChangeRequest->isExpired()) {
            $this->addFlash('error', $this->translator->trans('profile.email_change.invalid_token', [], 'profile'));
            return $this->redirectToRoute('app_profile_index');
        }

        if ($type === 'old') {
            $emailChangeRequest->setOldEmailConfirmed(true);
            $message = $this->translator->trans('profile.email_change.old_email_confirmed', [], 'profile');
        } elseif ($type === 'new') {
            $emailChangeRequest->setNewEmailConfirmed(true);
            $message = $this->translator->trans('profile.email_change.new_email_confirmed', [], 'profile');
        } else {
            $this->addFlash('error', $this->translator->trans('profile.email_change.invalid_type', [], 'profile'));
            return $this->redirectToRoute('app_profile_index');
        }

        $this->entityManager->flush();

        // Check if new email is confirmed (old email confirmation is optional)
        if ($type === 'new' && $emailChangeRequest->isNewEmailConfirmed()) {
            $this->completeEmailChange($emailChangeRequest);
            $this->addFlash('success', $this->translator->trans('profile.email_change.completed', [], 'profile'));
        } else {
            $this->addFlash('success', $message);
        }

        return $this->redirectToRoute('app_profile_index');
    }

    private function sendConfirmationEmails(EmailChangeRequest $emailChangeRequest): void
    {
        $user = $emailChangeRequest->getUser();

        // Get user's preferred locale, fallback to default locale
        $locale = $user->getLocale() ?? $this->getParameter('kernel.default_locale');

        // Prepare template locale with fallback mechanism
        $templateLocale = $locale;
        $oldHtmlTemplate = sprintf('email/email_change_old.%s.html.twig', $templateLocale);
        $oldTxtTemplate = sprintf('email/email_change_old.%s.txt.twig', $templateLocale);
        $newHtmlTemplate = sprintf('email/email_change_new.%s.html.twig', $templateLocale);
        $newTxtTemplate = sprintf('email/email_change_new.%s.txt.twig', $templateLocale);

        // Check if templates exist, fallback to German if not
        if (!$this->container->get('twig')->getLoader()->exists($oldHtmlTemplate)) {
            $templateLocale = 'de';
            $oldHtmlTemplate = sprintf('email/email_change_old.%s.html.twig', $templateLocale);
            $oldTxtTemplate = sprintf('email/email_change_old.%s.txt.twig', $templateLocale);
            $newHtmlTemplate = sprintf('email/email_change_new.%s.html.twig', $templateLocale);
            $newTxtTemplate = sprintf('email/email_change_new.%s.txt.twig', $templateLocale);
        }

        $oldEmailSubject = $this->translator->trans('profile.email_change.old_email_subject', [], 'profile', $locale);

        $oldEmailData = [
            'user' => $user,
            'emailChangeRequest' => $emailChangeRequest,
            'confirmUrl' => $this->generateUrl('app_email_change_confirm', [
                'token' => $emailChangeRequest->getToken(),
                'type' => 'old'
            ], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL)
        ];

        $oldEmail = (new Email())
            ->from('noreply@example.com')
            ->to($emailChangeRequest->getOldEmail())
            ->subject($oldEmailSubject)
            ->html($this->renderView($oldHtmlTemplate, $oldEmailData))
            ->text($this->renderView($oldTxtTemplate, $oldEmailData));

        $newEmailSubject = $this->translator->trans('profile.email_change.new_email_subject', [], 'profile', $locale);
        $newEmailData = [
            'user' => $user,
            'emailChangeRequest' => $emailChangeRequest,
            'confirmUrl' => $this->generateUrl('app_email_change_confirm', [
                'token' => $emailChangeRequest->getToken(),
                'type' => 'new'
            ], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL)
        ];

        $newEmail = (new Email())
            ->from('noreply@example.com')
            ->to($emailChangeRequest->getNewEmail())
            ->subject($newEmailSubject)
            ->html($this->renderView($newHtmlTemplate, $newEmailData))
            ->text($this->renderView($newTxtTemplate, $newEmailData));

        $this->mailer->send($oldEmail);
        $this->mailer->send($newEmail);
    }

    private function completeEmailChange(EmailChangeRequest $emailChangeRequest): void
    {
        $user = $emailChangeRequest->getUser();
        $user->setEmailAddress($emailChangeRequest->getNewEmail());

        $this->entityManager->remove($emailChangeRequest);
        $this->entityManager->flush();
    }
}
