<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TutorialsController extends AbstractController
{
    #[Route('/tutorials', name: 'app_tutorials')]
    public function index(): Response
    {
        return $this->render('tutorials/index.html.twig');
    }
}


