<?php

namespace App\Security;

use App\Entity\User;
use App\Security\CustomUserProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;

class Shop2LaserAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const LOGIN_ROUTE = 'app_login';

    private AuthenticationSuccessHandler $successHandler;

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
        private CustomUserProvider $userProvider,
        ?AuthenticationSuccessHandler $successHandler = null
    ) {
        // The success handler will be injected by Symfony's DI container
        // We don't create it manually here anymore
        $this->successHandler = $successHandler;
    }

    public function authenticate(Request $request): Passport
    {
        $emailAddress = $request->request->get('emailAddress');

        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $emailAddress);

        $userBadge = new UserBadge($emailAddress, function ($userIdentifier) use ($request) {
            try {
                $user = $this->userProvider->loadUserByIdentifier($userIdentifier);
                
                if ($user && !$user->isVerified()) {
                    // Store identifier in session for resend verification page
                    $request->getSession()->set('unverified_login_email', $userIdentifier);
                    // Don't throw an exception - let the login page handle this with the orange section
                    throw new CustomUserMessageAuthenticationException('');
                } else {
                    // Clear unverified_login_email if user doesn't exist or is verified
                    $request->getSession()->remove('unverified_login_email');
                }

                return $user;
            } catch (CustomUserMessageAuthenticationException $e) {
                // Don't clear unverified_login_email for unverified users
                throw $e;
            } catch (\Exception $e) {
                // Clear unverified_login_email if user doesn't exist
                $request->getSession()->remove('unverified_login_email');
                throw $e;
            }
        });

        return new Passport(
            $userBadge,
            new PasswordCredentials($request->request->get('password')),
            [
                new CsrfTokenBadge('authenticate', $request->request->get('_csrf_token')),
                new RememberMeBadge(),
            ]
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // Delegate to our custom success handler
        return $this->successHandler->onAuthenticationSuccess($request, $token, $firewallName);
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate(self::LOGIN_ROUTE);
    }
}
