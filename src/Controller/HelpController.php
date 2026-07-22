<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/help')]
class HelpController extends AbstractController
{
    #[Route(name: 'app_help_index')]
    public function index(): Response
    {
        return $this->render('help/index.html.twig');
    }

    #[Route('/etsy-integration', name: 'app_help_etsy_integration')]
    public function etsyIntegration(): Response
    {
        return $this->render('help/etsy_integration.html.twig');
    }

    #[Route('/getting-started', name: 'app_help_getting_started')]
    public function gettingStarted(): Response
    {
        return $this->render('help/getting_started.html.twig');
    }

    #[Route('/laser-setup', name: 'app_help_laser_setup')]
    public function laserSetup(): Response
    {
        return $this->render('help/laser_setup.html.twig');
    }
}
