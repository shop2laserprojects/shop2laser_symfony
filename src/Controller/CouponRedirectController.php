<?php

namespace App\Controller;

use App\Repository\CouponRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Annotation\Route;

class CouponRedirectController extends AbstractController
{
    #[Route('/coupon/{couponCode}', name: 'app_coupon_redirect', requirements: ['couponCode' => '[a-zA-Z0-9]+'])]
    public function redirectWithCoupon(
        string $couponCode,
        CouponRepository $couponRepository,
        SessionInterface $session
    ): Response {
        // Check if the coupon code exists and is valid
        $coupon = $couponRepository->findValidCouponByCode($couponCode);

        if ($coupon) {
            // Store the coupon code in the session
            $session->set('registration_coupon_code', $couponCode);

            // Add a flash message to inform the user
            $this->addFlash('success', 'Gutscheincode wurde erfolgreich angewendet.');
        }

        // Redirect to the homepage
        return $this->redirectToRoute('app_landing');
    }
}
