<?php

namespace App\Service;

use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class SvgFileService
{
    private LoggerInterface $logger;
    private SvgSanitizerService $svgSanitizer;

    public function __construct(LoggerInterface $logger, SvgSanitizerService $svgSanitizer)
    {
        $this->logger = $logger;
        $this->svgSanitizer = $svgSanitizer;
    }

    /**
     * Prüft ob eine Datei eine SVG-Datei ist
     */
    public function isSvgFile(UploadedFile $file): bool
    {
        // Prüfe MIME-Type
        $mimeType = $file->getMimeType();
        if ($mimeType === 'image/svg+xml') {
            return true;
        }

        // Fallback: Prüfe Dateiendung
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'svg') {
            return true;
        }

        // Zusätzliche Prüfung: Lese Dateiinhalt und prüfe auf SVG-Struktur
        try {
            $content = file_get_contents($file->getPathname());
            if ($content && $this->svgSanitizer->validate($content)) {
                return true;
            }
        } catch (Exception $e) {
            $this->logger->debug('Failed to validate SVG file content', [
                'error' => $e->getMessage(),
                'filename' => $file->getClientOriginalName()
            ]);
        }

        return false;
    }

    /**
     * Verarbeitet eine SVG-Datei (Optimierung + Sanitization)
     * 
     * @param UploadedFile $file Die hochgeladene SVG-Datei
     * @return string Der verarbeitete SVG-Inhalt
     * @throws Exception Wenn die Verarbeitung fehlschlägt
     */
    public function processSvgFile(UploadedFile $file): string
    {
        if (!$this->isSvgFile($file)) {
            throw new Exception('File is not a valid SVG file');
        }

        // Lese SVG-Inhalt
        $svgContent = file_get_contents($file->getPathname());
        if ($svgContent === false) {
            throw new Exception('Failed to read SVG file content');
        }

        // Größenprüfung
        if (strlen($svgContent) > 2 * 1024 * 1024) { // 2MB Limit
            throw new Exception('SVG file is too large (max 2MB)');
        }

        try {
            // Verarbeite SVG mit SVGO-Optimierung und Sanitization
            $processedSvg = $this->svgSanitizer->sanitize($svgContent, true);

            $this->logger->info('SVG file processed successfully', [
                'filename' => $file->getClientOriginalName(),
                'original_size' => strlen($svgContent),
                'processed_size' => strlen($processedSvg),
                'compression_ratio' => round((1 - strlen($processedSvg) / strlen($svgContent)) * 100, 2) . '%'
            ]);

            return $processedSvg;

        } catch (Exception $e) {
            $this->logger->error('Failed to process SVG file', [
                'filename' => $file->getClientOriginalName(),
                'error' => $e->getMessage()
            ]);
            throw new Exception('SVG processing failed: ' . $e->getMessage());
        }
    }

    /**
     * Speichert verarbeiteten SVG-Inhalt in eine Datei
     * 
     * @param string $svgContent Der SVG-Inhalt
     * @param string $filePath Der Zielpfad
     * @return bool True wenn erfolgreich gespeichert
     */
    public function saveSvgToFile(string $svgContent, string $filePath): bool
    {
        try {
            // Stelle sicher, dass das Verzeichnis existiert
            $directory = dirname($filePath);
            if (!is_dir($directory)) {
                if (!mkdir($directory, 0755, true)) {
                    throw new Exception("Failed to create directory: {$directory}");
                }
            }

            // Schreibe SVG-Inhalt in Datei
            if (file_put_contents($filePath, $svgContent) === false) {
                throw new Exception("Failed to write SVG content to file: {$filePath}");
            }

            $this->logger->debug('SVG content saved to file', [
                'file_path' => $filePath,
                'content_size' => strlen($svgContent)
            ]);

            return true;

        } catch (Exception $e) {
            $this->logger->error('Failed to save SVG to file', [
                'file_path' => $filePath,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Verarbeitet und speichert eine SVG-Datei direkt
     * 
     * @param UploadedFile $file Die hochgeladene SVG-Datei
     * @param string $targetPath Der Zielpfad
     * @return bool True wenn erfolgreich verarbeitet und gespeichert
     */
    public function processAndSaveSvgFile(UploadedFile $file, string $targetPath): bool
    {
        try {
            $processedSvg = $this->processSvgFile($file);
            return $this->saveSvgToFile($processedSvg, $targetPath);

        } catch (Exception $e) {
            $this->logger->error('Failed to process and save SVG file', [
                'filename' => $file->getClientOriginalName(),
                'target_path' => $targetPath,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Gibt Informationen über eine SVG-Datei zurück
     */
    public function getSvgFileInfo(UploadedFile $file): array
    {
        $info = [
            'is_svg' => false,
            'mime_type' => $file->getMimeType(),
            'extension' => $file->getClientOriginalExtension(),
            'size' => $file->getSize(),
            'valid' => false
        ];

        if ($this->isSvgFile($file)) {
            $info['is_svg'] = true;
            
            try {
                $content = file_get_contents($file->getPathname());
                if ($content) {
                    $info['valid'] = $this->svgSanitizer->validate($content);
                    $info['content_size'] = strlen($content);
                }
            } catch (Exception $e) {
                $this->logger->debug('Failed to get SVG file info', [
                    'error' => $e->getMessage()
                ]);
            }
        }

        return $info;
    }
}
