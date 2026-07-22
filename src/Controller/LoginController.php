<?php

namespace App\Controller;

use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class LoginController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function index(AuthenticationUtils $authenticationUtils, Request $request): Response
    {
        // get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();
        // last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        // Check if user just registered
        $justRegistered = $request->getSession()->get('just_registered', false);
        $registrationEmail = $request->getSession()->get('registration_email');

        // Check if user tried to login with unverified email
        $unverifiedLoginEmail = $request->getSession()->get('unverified_login_email');

        // Clear the session flags after reading them, but only if there's no login error
        // This prevents the messages from disappearing when user enters wrong credentials
        // Note: unverified_login_email is now managed by the Shop2LaserAuthenticator
        if (!$error) {
            $request->getSession()->remove('just_registered');
            $request->getSession()->remove('registration_email');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
            'just_registered' => $justRegistered,
            'registration_email' => $registrationEmail,
            'unverified_login_email' => $unverifiedLoginEmail
        ]);
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
