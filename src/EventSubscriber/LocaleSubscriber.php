<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class LocaleSubscriber implements EventSubscriberInterface
{
    private string $defaultLocale;
    private Security $security;
    private ?string $localeToSave = null;

    public function __construct(Security $security, string $defaultLocale = 'en')
    {
        $this->security = $security;
        $this->defaultLocale = $defaultLocale;
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        // Skip if this is not the main request
        if (!$event->isMainRequest()) {
            return;
        }

        $locale = null;
        $shouldUpdateCookie = false;

        // First priority: Check for URL parameter ?lang=
        $langParam = $request->query->get('lang');
        if ($langParam && in_array($langParam, ['en', 'de', 'es'])) {
            $locale = $langParam;
            $shouldUpdateCookie = true; // Mark that we need to update the cookie

            // Save to session for persistence - this overrides any existing session locale
            if ($request->hasSession()) {
                $request->getSession()->set('_locale', $locale);
            }
        } else {
            // Only check other sources if no URL parameter is present

            // Second priority: Check if there's a logged-in user with a locale preference
            $user = $this->security->getUser();
            if ($user instanceof User && $user->getLocale()) {
                $locale = $user->getLocale();
            }

            // Third priority: Try to get locale from session (before cookie!)
            if (!$locale && $request->hasSession() && $request->getSession()->has('_locale')) {
                $locale = $request->getSession()->get('_locale');
            }

            // Fourth priority: Try to get locale from cookie
            if (!$locale) {
                $locale = $request->cookies->get('locale');
            }
        }

        // If we have a locale, set it in the request
        if ($locale && in_array($locale, ['en', 'de', 'es'])) {
            $request->setLocale($locale);
            $request->attributes->set('_locale', $locale);

            // Also update the session if needed (in case it wasn't set by URL param)
            if ($request->hasSession()) {
                $request->getSession()->set('_locale', $locale);
            }

            // Store locale to update cookie if needed
            if ($shouldUpdateCookie) {
                $this->localeToSave = $locale;
            }
        } else {
            // If no valid locale found, use the default
            $request->setLocale($this->defaultLocale);
            $request->attributes->set('_locale', $this->defaultLocale);

            // Store the default locale in the session
            if ($request->hasSession() && $request->getSession()->isStarted()) {
                $request->getSession()->set('_locale', $this->defaultLocale);
            }
        }

    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        // Skip if this is not the main request
        if (!$event->isMainRequest()) {
            return;
        }

        // If we need to update the locale cookie
        if ($this->localeToSave !== null) {
            $response = $event->getResponse();
            $cookie = new Cookie(
                'locale',
                $this->localeToSave,
                time() + 365 * 24 * 3600, // 1 year
                '/',
                null,
                false, // not secure for development
                false  // httponly = false to allow JS access
            );
            $response->headers->setCookie($cookie);
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Must be registered before the default Locale listener
            KernelEvents::REQUEST => [['onKernelRequest', 20]],
            KernelEvents::RESPONSE => [['onKernelResponse', 0]],
        ];
    }
}
