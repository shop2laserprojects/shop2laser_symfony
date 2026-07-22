<?php

namespace App\Controller;

use App\Repository\FontRepository;
use App\Service\FontsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/secure-font')]
final class SecureFontController extends AbstractController
{
    #[Route('/{uuid}/{filename}', name: 'app_secure_font', methods: ['GET'])]
    public function serveFont(
        string $uuid,
        string $filename,
        FontRepository $fontRepository,
        FontsService $fontsService
    ): Response {
        // Finde die Font anhand der UUID
        $font = $fontRepository->findOneBy(['uuid' => $uuid]);

        if (!$font) {
            throw $this->createNotFoundException('Font nicht gefunden');
        }

        // Prüfe, ob der Benutzer berechtigt ist, diese Font zu sehen
        $currentUser = $this->getUser();
        if (!$currentUser || $font->getUser() !== $currentUser) {
            // Zusätzliche Prüfung: Admin-Berechtigung
            if (!$this->isGranted('ROLE_ADMIN')) {
                throw $this->createAccessDeniedException('Zugriff verweigert');
            }
        }

        // Prüfe, ob der Dateiname übereinstimmt (zusätzliche Sicherheit)
        if ($font->getFilename() !== $filename) {
            throw $this->createNotFoundException('Datei nicht gefunden');
        }

        // Hole den tatsächlichen Dateipfad
        $filePath = $fontsService->getFontPath($font);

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
