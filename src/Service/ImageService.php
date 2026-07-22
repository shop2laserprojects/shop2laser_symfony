<?php

namespace App\Service;

use App\Entity\Image;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use DOMDocument;

class ImageService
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
     * @param string $svgContent
     * @return string
     */
    private function cleanupSvg(string $svgContent): string
    {
        // Load SVG as DOMDocument
        $doc = new DOMDocument();
        $doc->loadXML($svgContent);
        
        // Get SVG root element
        $svgElement = $doc->getElementsByTagName('svg')->item(0);
        if (!$svgElement) {
            return $svgContent;
        }
        
        // Extrahiere viewBox wenn vorhanden
        $viewBox = $svgElement->getAttribute('viewBox');
        if (empty($viewBox)) {
            // Wenn kein viewBox vorhanden, erstelle einen aus width/height
            $width = $svgElement->getAttribute('width');
            $height = $svgElement->getAttribute('height');
            
            // Entferne Einheiten (px, mm, etc.)
            $width = preg_replace('/[^0-9.]/', '', $width);
            $height = preg_replace('/[^0-9.]/', '', $height);
            
            if ($width && $height) {
                $viewBox = "0 0 $width $height";
                $svgElement->setAttribute('viewBox', $viewBox);
            }
        }
        
        // Entferne feste width/height Attribute
        $svgElement->removeAttribute('width');
        $svgElement->removeAttribute('height');
        
        // Füge viewBox hinzu, wenn einer erstellt wurde
        if ($viewBox) {
            $svgElement->setAttribute('viewBox', $viewBox);
        }
        
        // Konvertiere zurück zu String
        return $doc->saveXML($doc->documentElement);
    }

    /**
     * Lädt ein Bild für einen Benutzer
     *
     * @param string $imageName Name des Bildes
     * @param User $user Benutzer
     * @return array|null Bildinformationen oder null, wenn nicht gefunden
     */
    public function loadImage(string $imageName, User $user): ?array
    {
        $imageEntity = $this->entityManager->getRepository(Image::class)->findOneBy([
            'name' => $imageName,
            'user' => $user
        ]);

        if (!$imageEntity) {
            return null;
        }

        $imagePath = $this->getImagePath($imageEntity);

        if (!file_exists($imagePath)) {
            return null;
        }

        // Dateiinhalt lesen und Base64-kodieren
        $imageData = file_get_contents($imagePath);
        $base64Image = base64_encode($imageData);

        // MIME-Typ bestimmen
        $mimeType = mime_content_type($imagePath);

        $imageData = [
            'content' => preg_replace('/<\?xml[^>]*\?>\s*/i', '', $imageData),
            'base64' => $base64Image,
            'mimeType' => $mimeType,
            'dataUri' => "data:{$mimeType};base64,{$base64Image}",
            'path' => $imagePath,
            'entity' => $imageEntity,
            'preserve_original_color' => $imageEntity->getPreserveOriginalColor()
        ];
        
        // Bestehender Code zum Laden des Bildes...
        
        if ($imageData && str_contains($imageData['content'], '<svg')) {
            $imageData['content'] = $this->cleanupSvg($imageData['content']);
        }
        
        return $imageData;
    }

    /**
     * Ermittelt das Benutzerverzeichnis für Bilder
     *
     * @param User $user Benutzer
     * @return string Vollständiger Pfad zum Benutzerverzeichnis
     */
    public function getUserDirectory(User $user): string
    {
        $safeUsername = $user->getUuid();
        return $this->parameterBag->get('images_directory') . '/' . $safeUsername;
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
     * Ermittelt den Dateipfad zu einem Bild
     *
     * @param Image $image Bild-Entity
     * @return string Vollständiger Pfad zur Bilddatei
     */
    public function getImagePath(Image $image): string
    {
        $userDirectory = $this->getUserDirectory($image->getUser());
        return $userDirectory . '/' . $image->getFilename();
    }

    /**
     * Ermittelt die URL zu einem Bild (für Web-Zugriff)
     *
     * @param Image $image Bild-Entity
     * @return string Relative URL zur Bilddatei
     */
    public function getImageUrl(Image $image): string
    {
        $safeUsername = $this->getSafeUsername($image->getUser());
        return 'uploads/images/' . $safeUsername . '/' . $image->getFilename();
    }

    /**
     * Ermittelt die URL zu einem Bild basierend auf Benutzer-UUID und Dateiname
     *
     * @param string $userUuid Benutzer-UUID
     * @param string $filename Dateiname
     * @return string Relative URL zur Bilddatei
     */
    public function getImageUrlByUserUuidAndFilename(string $userUuid, string $filename): string
    {
        return 'uploads/images/' . $userUuid . '/' . $filename;
    }

    /**
     * Passt die Bildgröße an den verfügbaren Platz an
     *
     * @param float $imageWidth Ursprüngliche Bildbreite
     * @param float $imageHeight Ursprüngliche Bildhöhe
     * @param float $maxWidth Maximale Breite
     * @param float $maxHeight Maximale Höhe
     * @param float $scale Skalierungsfaktor (0.0 - 1.0)
     * @return array Angepasste Bildgröße [width, height]
     */
    public function adjustImageSize(
        float $imageWidth,
        float $imageHeight,
        float $maxWidth,
        float $maxHeight,
        float $scale = 1
    ): array {
        // Maximale Dimensionen mit Skalierungsfaktor anpassen
        $maxWidth *= $scale;
        $maxHeight *= $scale;

        // Seitenverhältnis beibehalten
        $ratio = $imageWidth / $imageHeight;

        if ($imageWidth > $maxWidth) {
            $imageWidth = $maxWidth;
            $imageHeight = $imageWidth / $ratio;
        }

        if ($imageHeight > $maxHeight) {
            $imageHeight = $maxHeight;
            $imageWidth = $imageHeight * $ratio;
        }

        return [
            'width' => $imageWidth,
            'height' => $imageHeight
        ];
    }

    public function getSanitizedSvg(string $svgContent): string
    {
        // Load SVG as DOMDocument
        $doc = new DOMDocument();
        $doc->loadXML($svgContent);

        // Get SVG root element
        $svgElement = $doc->getElementsByTagName('svg')->item(0);
        if (!$svgElement) {
            return $svgContent;
        }

        // Extrahiere oder erstelle viewBox
        $viewBox = $svgElement->getAttribute('viewBox');
        $width = $svgElement->getAttribute('width');
        $height = $svgElement->getAttribute('height');

        // Entferne Einheiten (px, mm, etc.)
        $width = preg_replace('/[^0-9.]/', '', $width);
        $height = preg_replace('/[^0-9.]/', '', $height);

        if (empty($viewBox) && $width && $height) {
            $viewBox = "0 0 $width $height";
            $svgElement->setAttribute('viewBox', $viewBox);
        } elseif (!empty($viewBox) && (!$width || !$height)) {
            // Wenn viewBox vorhanden ist aber keine Dimensionen, extrahiere sie aus viewBox
            preg_match('/0 0 ([0-9.]+) ([0-9.]+)/', $viewBox, $matches);
            if (isset($matches[1], $matches[2])) {
                $width = $matches[1];
                $height = $matches[2];
            }
        }

        // Setze die Dimensionen explizit
        if ($width && $height) {
            $svgElement->setAttribute('width', $width);
            $svgElement->setAttribute('height', $height);
        }

        return $doc->saveXML($doc->documentElement);
    }
}