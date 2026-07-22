<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds critical security headers to all responses
 * SECURITY: Prevents XSS, clickjacking, MIME-sniffing attacks
 */
class SecurityHeadersListener implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        $request = $event->getRequest();

        // CRITICAL SECURITY HEADERS

        // 1. X-Frame-Options: Prevent clickjacking attacks
        if (!$response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }

        // 2. X-Content-Type-Options: Prevent MIME-sniffing attacks
        if (!$response->headers->has('X-Content-Type-Options')) {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }

        // 3. X-XSS-Protection: Enable XSS filtering (legacy browsers)
        if (!$response->headers->has('X-XSS-Protection')) {
            $response->headers->set('X-XSS-Protection', '1; mode=block');
        }

        // 4. Referrer-Policy: Control referrer information
        if (!$response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        // 5. Strict-Transport-Security: Force HTTPS (only for HTTPS responses)
        if ($request->isSecure() && !$response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        // 6. Content-Security-Policy: Prevent XSS and code injection
        if (!$response->headers->has('Content-Security-Policy')) {
            $csp = $this->buildContentSecurityPolicy($request);
            $response->headers->set('Content-Security-Policy', $csp);
        }

        // 7. Permissions-Policy: Control browser features
        if (!$response->headers->has('Permissions-Policy')) {
            $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
        }

        // 8. Remove potentially sensitive headers
        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');
    }

    private function buildContentSecurityPolicy($request): string
    {
        $path = $request->getPathInfo();
        $baseUrl = $request->getSchemeAndHttpHost();

        // SPECIAL: API Documentation needs external resources for Swagger UI
        if (str_starts_with($path, '/api/doc')) {
            return "default-src 'self'; " .
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' cdn.jsdelivr.net; " .
                "style-src 'self' 'unsafe-inline' cdn.jsdelivr.net; " .
                "font-src 'self' data: cdn.jsdelivr.net; " .
                "img-src 'self' data: cdn.jsdelivr.net; " .
                "connect-src 'self'; " .
                "frame-ancestors 'none'; " .
                "base-uri 'self';";
        }

        // Regular API endpoints (sehr restriktiv) 
        if (str_starts_with($path, '/api/')) {
            return "default-src 'none'; frame-ancestors 'none';";
        }

        // CSP for web interface
        // IMPORTANT: shop2laser:// protocol is allowed in frame-src and navigate-to for Epilog laser integration
        return sprintf(
            "default-src 'self'; " .
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' data: %s; " .
            "style-src 'self' 'unsafe-inline' %s fonts.googleapis.com; " .
            "font-src 'self' fonts.gstatic.com; " .
            "img-src 'self' data: %s; " .
            "frame-src 'self' https://www.youtube-nocookie.com shop2laser:; " .
            "connect-src 'self' %s; " .
            "navigate-to 'self' shop2laser:; " .
            "frame-ancestors 'none'; " .
            "base-uri 'self'; " .
            "form-action 'self';",
            $baseUrl,
            $baseUrl,
            $baseUrl,
            $baseUrl
        );
    }
}
