<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class CampaignRedirectController extends AbstractController
{
    #[Route('/fespa2025', name: 'app_campaign_fespa2025')]
    public function fespa2025(): Response
    {
        // Redirect to the coupon URL
        return $this->redirectToRoute('app_coupon_redirect', [
            'couponCode' => 'FESPA2025'
        ]);
    }
}
