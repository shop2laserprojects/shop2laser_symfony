<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LandingController extends AbstractController
{
    #[Route('/', name: 'app_landing')]
    public function index(): Response
    {
        // If user is already logged in, redirect to the task index
        if ($this->getUser()) {
            return $this->redirectToRoute('app_task_index');
        }
        return $this->redirectToRoute('app_login');
    }
}
