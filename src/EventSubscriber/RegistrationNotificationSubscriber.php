<?php

namespace App\EventSubscriber;

use App\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

class RegistrationNotificationSubscriber implements EventSubscriberInterface
{
    private MailerInterface $mailer;
    private TranslatorInterface $translator;
    private EntityManagerInterface $entityManager;
    private string $adminEmail;

    public function __construct(
        MailerInterface $mailer,
        TranslatorInterface $translator,
        EntityManagerInterface $entityManager
    ) {
        $this->mailer = $mailer;
        $this->translator = $translator;
        $this->entityManager = $entityManager;
        $this->adminEmail = 'info@example.com';
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'onKernelRequest',
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $session = $request->getSession();

        // Check if we have a newly registered user in the session
        if ($session->has('new_user_registered')) {
            $userId = $session->get('new_user_registered');
            $session->remove('new_user_registered');

            $user = $this->entityManager->getRepository(User::class)->find($userId);
            if ($user) {
                $this->sendAdminNotification($user);
            }
        }
    }

    private function sendAdminNotification(User $user): void
    {
        // Get the user's locale or fallback to default
        $locale = $user->getLocale() ?: 'en';

        $email = (new TemplatedEmail())
            ->from(new Address('info@example.com',
                $this->translator->trans('security.register.email.sender_name', [], 'security', $locale)))
            ->to(new Address($this->adminEmail))
            ->subject($this->translator->trans('security.register.admin_notification.subject', [], 'security', $locale))
            ->htmlTemplate('email/admin_registration_notification.' . $locale . '.html.twig')
            ->textTemplate('email/admin_registration_notification.' . $locale . '.txt.twig')
            ->context([
                'user' => $user,
                'registrationDate' => new DateTime()
            ]);

        $this->mailer->send($email);
    }
}
