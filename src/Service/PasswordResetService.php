<?php

namespace App\Service;

use App\Entity\PasswordResetToken;
use App\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PasswordResetService
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $passwordHasher,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $router,
        private TranslatorInterface $translator
    ) {
    }

    public function createAndSendToken(User $user): void
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = new DateTime('+1 hour');

        $reset = new PasswordResetToken();
        $reset->setUser($user)
            ->setToken($token)
            ->setExpiresAt($expiresAt);

        $this->em->persist($reset);
        $this->em->flush();

        $resetLink = $this->router->generate(
            'app_password_reset_confirm',
            ['token' => $token],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        // Get the user's locale or fallback to default
        $locale = $user->getLocale() ?: 'de';

        $email = (new TemplatedEmail())
            ->from(new Address('info@example.com',
                $this->translator->trans('security.password_reset.email.sender_name', [], 'security', $locale)))
            ->to(new Address($user->getEmailAddress()))
            ->subject($this->translator->trans('security.password_reset.email.subject', [], 'security', $locale))
            ->htmlTemplate('email/password_reset_email.' . $locale . '.html.twig')
            ->textTemplate('email/password_reset_email.' . $locale . '.txt.twig')
            ->context([
                'user' => $user,
                'resetLink' => $resetLink,
            ]);

        $this->mailer->send($email);
    }

    public function updatePassword(User $user, string $newPassword): void
    {
        $hashed = $this->passwordHasher->hashPassword($user, $newPassword);
        $user->setPassword($hashed);
        $this->em->persist($user);
        $this->em->flush();
    }
}
