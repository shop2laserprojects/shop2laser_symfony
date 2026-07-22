<?php

namespace App\Service;

use App\Entity\Font;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

class FontsService
{
    private EntityManagerInterface $entityManager;
    private ParameterBagInterface $parameterBag;

    public function __construct(
        EntityManagerInterface $entityManager,
        ParameterBagInterface $parameterBag
    ) {
        $this->entityManager = $entityManager;
        $this->parameterBag = $parameterBag;
    }

    /**
     * Lädt eine Schrift für einen Benutzer
     *
     * @param string $fontName Name der Schrift
     * @param User $user Benutzer
     * @return array|null Schriftinformationen oder null, wenn nicht gefunden
     */
    public function loadFont(string $fontName, User $user): ?array
    {
        $fontEntity = $this->entityManager->getRepository(Font::class)->findOneBy([
            'name' => $fontName,
            'user' => $user
        ]);

        if (!$fontEntity) {
            return null;
        }

        $fontPath = $this->getFontPath($fontEntity);

        if (!file_exists($fontPath)) {
            return null;
        }

        // Dateiinhalt lesen und Base64-kodieren
        $fontData = file_get_contents($fontPath);
        $base64Font = base64_encode($fontData);

        // MIME-Typ bestimmen
        $mimeType = mime_content_type($fontPath);

        return [
            'content' => preg_replace('/<\?xml[^>]*\?>\s*/i', '', $fontData),
            'base64' => $base64Font,
            'mimeType' => $mimeType,
            'dataUri' => "data:{$mimeType};base64,{$base64Font}",
            'path' => $fontPath,
            'entity' => $fontEntity
        ];
    }

    /**
     * Ermittelt das Benutzerverzeichnis für Schriften
     *
     * @param User $user Benutzer
     * @return string Vollständiger Pfad zum Benutzerverzeichnis
     */
    public function getUserDirectory(User $user): string
    {
        $safeUsername = $user->getUuid();
        return $this->parameterBag->get('fonts_directory') . '/' . $safeUsername;
    }

    /**
     * Ermittelt den sicheren Benutzernamen für URLs
     *
     * @param User $user Benutzer
     * @return string Sicherer Benutzername für URLs
     */
    public function getSafeUsername(User $user): string
    {
        return $user->getUuid();
    }

    /**
     * Ermittelt den Dateipfad zu einer Schrift
     *
     * @param Font $font Schrift-Entity
     * @return string Vollständiger Pfad zur Schriftdatei
     */
    public function getFontPath(Font $font): string
    {
        $userDirectory = $this->getUserDirectory($font->getUser());
        return $userDirectory . '/' . $font->getFilename();
    }

    /**
     * Ermittelt die URL zu einer Schrift (für Web-Zugriff)
     *
     * @param Font $font Schrift-Entity
     * @return string Relative URL zur Schriftdatei
     */
    public function getFontUrl(Font $font): string
    {
        $safeUsername = $this->getSafeUsername($font->getUser());
        return 'uploads/fonts/' . $safeUsername . '/' . $font->getFilename();
    }

    /**
     * Ermittelt die URL zu einer Schrift basierend auf Benutzer-UUID und Dateiname
     *
     * @param string $userUuid Benutzer-UUID
     * @param string $filename Dateiname
     * @return string Relative URL zur Schriftdatei
     */
    public function getFontUrlByUserUuidAndFilename(string $userUuid, string $filename): string
    {
        return 'uploads/fonts/' . $userUuid . '/' . $filename;
    }

    /**
     * Gibt alle verfügbaren Schriften zurück, einschließlich der benutzerdefinierten Schriften
     *
     * @param User|null $user Benutzer, dessen benutzerdefinierte Schriften einbezogen werden sollen
     * @return array Liste der verfügbaren Schriftnamen
     */
    public function getAllAvailableFonts(?User $user = null): array
    {
        $fonts = [];

        // Standard-Systemschriften laden (falls vorhanden)
        // Diese können Sie aus einer Konfiguration oder Konstante laden

        if ($user !== null) {
            // Benutzerdefinierte Schriften aus der Datenbank laden
            $customFonts = $this->entityManager->getRepository(Font::class)
                ->findBy(['user' => $user]);

            foreach ($customFonts as $font) {
                $fonts[] = $font->getName();
            }
        }

        return array_unique($fonts);
    }


}
