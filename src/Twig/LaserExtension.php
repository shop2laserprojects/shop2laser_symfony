<?php

namespace App\Twig;

use App\Service\LaserService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class LaserExtension extends AbstractExtension
{
    private LaserService $laserService;

    public function __construct(LaserService $laserService)
    {
        $this->laserService = $laserService;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('laser_service', [$this, 'getLaserService']),
        ];
    }

    public function getLaserService(): LaserService
    {
        return $this->laserService;
    }
}
