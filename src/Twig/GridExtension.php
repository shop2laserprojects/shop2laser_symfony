<?php

namespace App\Twig;

use App\Service\GridService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class GridExtension extends AbstractExtension
{
    private GridService $gridService;

    public function __construct(GridService $gridService)
    {
        $this->gridService = $gridService;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('grid_service', [$this, 'getGridService']),
        ];
    }

    public function getGridService(): GridService
    {
        return $this->gridService;
    }
}
