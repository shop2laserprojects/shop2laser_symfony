<?php

namespace App\Twig;

use App\Entity\Font;
use App\Service\FontsService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class FontExtension extends AbstractExtension
{
    public function __construct(
        private FontsService $fontsService,
        private UrlGeneratorInterface $urlGenerator
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('font_path', [$this, 'getFontPath']),
            new TwigFunction('secure_font_path', [$this, 'getSecureFontPath']),
        ];
    }

    /**
     * @deprecated Verwende secure_font_path() für sichere Font-Pfade
     */
    public function getFontPath(string $userUuid, string $filename): string
    {
        return $this->fontsService->getFontUrlByUserUuidAndFilename($userUuid, $filename);
    }

    /**
     * Generiert eine sichere URL für eine Font über den SecureFontController
     */
    public function getSecureFontPath(Font $font): string
    {
        return $this->urlGenerator->generate('app_secure_font', [
            'uuid' => $font->getUuid(),
            'filename' => $font->getFilename()
        ]);
    }
}
