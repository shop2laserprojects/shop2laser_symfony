<?php

namespace App\Controller;

use App\Repository\ImageRepository;
use App\Service\ImageService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/secure-image')]
final class SecureImageController extends AbstractController
{
    #[Route('/{uuid}/{filename}', name: 'app_secure_image', methods: ['GET'])]
    public function serveImage(
        string $uuid,
        string $filename,
        ImageRepository $imageRepository,
        ImageService $imageService
    ): Response {
        // Finde das Bild anhand der UUID
        $image = $imageRepository->findOneBy(['uuid' => $uuid]);

        if (!$image) {
            throw $this->createNotFoundException('Bild nicht gefunden');
        }

        // Prüfe, ob der Benutzer berechtigt ist, dieses Bild zu sehen
        $currentUser = $this->getUser();
        if (!$currentUser || $image->getUser() !== $currentUser) {
            // Zusätzliche Prüfung: Admin-Berechtigung
            if (!$this->isGranted('ROLE_ADMIN')) {
                throw $this->createAccessDeniedException('Zugriff verweigert');
            }
        }

        // Prüfe, ob der Dateiname übereinstimmt (zusätzliche Sicherheit)
        if ($image->getFilename() !== $filename) {
            throw $this->createNotFoundException('Datei nicht gefunden');
        }

        // Hole den tatsächlichen Dateipfad
        $filePath = $imageService->getImagePath($image);

        if (!file_exists($filePath)) {
            throw $this->createNotFoundException('Datei existiert nicht');
        }

        // Erstelle eine sichere Antwort mit korrekten Headers
        $response = new BinaryFileResponse($filePath);

        // Setze Content-Type basierend auf Dateierweiterung
        $mimeType = mime_content_type($filePath) ?: 'application/octet-stream';
        $response->headers->set('Content-Type', $mimeType);

        // Cache-Headers für bessere Performance
        $response->headers->set('Cache-Control', 'private, max-age=3600');

        // Verhindere, dass der Browser die Datei als Download behandelt
        $response->headers->set('Content-Disposition', 'inline; filename="' . $filename . '"');

        return $response;
    }
}
