<?php

namespace App\Service;

use App\Entity\Color;
use App\Entity\User;
use App\Repository\ColorRepository;
use Doctrine\ORM\EntityManagerInterface;

class ColorService
{
    private ColorRepository $colorRepository;
    private EntityManagerInterface $entityManager;

    public function __construct(
        ColorRepository $colorRepository,
        EntityManagerInterface $entityManager
    ) {
        $this->colorRepository = $colorRepository;
        $this->entityManager = $entityManager;
    }

    /**
     * Get all colors accessible by a user
     */
    public function getAccessibleColors(?User $user = null): array
    {
        return $this->colorRepository->findAccessibleColors($user);
    }

    /**
     * Get color map for frontend (code => hex value)
     */
    public function getColorMap(?User $user = null): array
    {
        return $this->colorRepository->getColorMap($user);
    }

    /**
     * Get colors for select form fields
     */
    public function getColorsForForm(?User $user = null): array
    {
        return $this->colorRepository->getColorsForForm($user);
    }

    /**
     * Find a color by code
     */
    public function findByCode(string $code, ?User $user = null): ?Color
    {
        $colors = $this->colorRepository->findAccessibleColors($user);

        foreach ($colors as $color) {
            if ($color->getCode() === $code) {
                return $color;
            }
        }

        return null;
    }

    /**
     * Get default color (first system color)
     */
    public function getDefaultColor(): ?Color
    {
        $systemColors = $this->colorRepository->findSystemColors();
        return $systemColors[0] ?? null;
    }

    /**
     * Check if a color is used in products/elements
     * This will be implemented when refactoring ProductElements
     */
    public function isColorInUse(Color $color): bool
    {
        // TODO: Check if color is used in ProductElements
        // This will be implemented when we refactor the ProductElements
        return false;
    }

    /**
     * Get laser settings for a color
     */
    public function getLaserSettings(Color $color): array
    {
        return [
            'isVector' => $color->isVector(),
            'speed' => $color->getSpeed(),
            'power' => $color->getPower(),
            'frequency' => $color->getFrequency(),
            'resolution' => $color->getResolution(),
            'airAssist' => $color->isAirAssist(),
            'cycles' => $color->getCycles(),
        ];
    }

    /**
     * Import colors from old enum (used in migration)
     */
    public function importFromEnum(array $colorData): void
    {
        foreach ($colorData as $data) {
            $color = new Color();
            $color->setCode($data['code']);
            $color->setHexValue($data['hex']);
            $color->setName($data['name']);
            $color->setIsVector(false);

            $this->entityManager->persist($color);
        }

        $this->entityManager->flush();
    }
}
