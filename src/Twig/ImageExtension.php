<?php

namespace App\Twig;

use App\Entity\Image;
use App\Service\ImageService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class ImageExtension extends AbstractExtension
{
    public function __construct(
        private ImageService $imageService,
        private UrlGeneratorInterface $urlGenerator
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('image_path', [$this, 'getImagePath']),
            new TwigFunction('secure_image_path', [$this, 'getSecureImagePath']),
        ];
    }

    /**
     * @deprecated Verwende secure_image_path() für sichere Bildpfade
     */
    public function getImagePath(string $userUuid, string $filename): string
    {
        return $this->imageService->getImageUrlByUserUuidAndFilename($userUuid, $filename);
    }

    /**
     * Generiert eine sichere URL für ein Bild über den SecureImageController
     */
    public function getSecureImagePath(Image $image): string
    {
        return $this->urlGenerator->generate('app_secure_image', [
            'uuid' => $image->getUuid(),
            'filename' => $image->getFilename()
        ]);
    }
}
