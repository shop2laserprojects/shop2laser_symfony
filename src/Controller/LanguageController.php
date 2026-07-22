<?php

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class LanguageController extends AbstractController
{
    public function __construct(
        private TranslatorInterface $translator
    ) {
    }

    /**
     * Switch the application language.
     */
    #[Route('/language/{locale}', name: 'app_language_switch')]
    public function switchLanguage(Request $request, string $locale, EntityManagerInterface $entityManager): Response
    {
        // Validate locale (only allow 'en', 'de' and 'es')
        if (!($locale == 'en' || $locale == 'de' || $locale == 'es')) {
            $locale = 'en'; // Default to English if invalid locale
        }

        // Get the referer URL to redirect back to the previous page
        $referer = $request->headers->get('referer');

        // If no referer, redirect to homepage
        if (!$referer) {
            $referer = $this->generateUrl('app_task_index');
        }

        // Create a redirect response to go back to the previous page
        $response = $this->redirect($referer);

        // Set a cookie with the locale
        $cookie = new Cookie(
            'locale',      // Cookie name
            $locale,       // Cookie value
            time() + 365 * 24 * 60 * 60, // Expires in 1 year
            '/',           // Path
            null,          // Domain
            false,         // Secure
            false,         // HttpOnly
            false,         // Raw
            'lax'          // SameSite
        );
        $response->headers->setCookie($cookie);


        // Also set the locale in the session and request
        if ($request->hasSession()) {
            $session = $request->getSession();
            $session->set('_locale', $locale);
        }

        // Set the locale in the request and translator so that translations use the new locale immediately
        $request->setLocale($locale);
        $this->translator->setLocale($locale);

        // If user is logged in, update their locale preference
        $user = $this->getUser();
        if ($user instanceof User) {
            $user->setLocale($locale);
            $entityManager->persist($user);
            $entityManager->flush();
        }

        return $response;
    }
}
