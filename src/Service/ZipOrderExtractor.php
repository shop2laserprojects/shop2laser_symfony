<?php

namespace App\Service;

use Psr\Log\LoggerInterface;

/**
 * Service zum Entpacken und Extrahieren von Amazon Order ZIP-Dateien
 */
class ZipOrderExtractor
{
    public function __construct(
        private LoggerInterface $logger
    ) {
    }

    /**
     * Entpackt ZIP und extrahiert JSON + Assets
     *
     * @return array{json: array, images: array, svgs: array}
     */
    public function extract(string $zipContent): array
    {
        $tempZipFile = tempnam(sys_get_temp_dir(), 'order_import_');
        file_put_contents($tempZipFile, $zipContent);

        try {
            $zip = new \ZipArchive();
            if ($zip->open($tempZipFile) !== true) {
                throw new \RuntimeException('ZIP-Datei konnte nicht geöffnet werden');
            }

            $extracted = [
                'json' => [],
                'images' => [],
                'svgs' => [],
            ];

            // Temporäres Verzeichnis für entpackte Dateien
            $tempDir = sys_get_temp_dir() . '/order_import_' . uniqid();
            mkdir($tempDir);

            // Alle Dateien extrahieren
            $zip->extractTo($tempDir);
            $zip->close();

            // Dateien durchgehen
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($tempDir),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $file) {
                if ($file->isFile()) {
                    $extension = strtolower($file->getExtension());
                    $content = file_get_contents($file->getRealPath());

                    if ($extension === 'json') {
                        $jsonData = json_decode($content, true);
                        if (json_last_error() === JSON_ERROR_NONE) {
                            $extracted['json'][] = $jsonData;
                        }
                    } elseif (in_array($extension, ['jpg', 'jpeg', 'png'])) {
                        $extracted['images'][] = [
                            'filename' => $file->getFilename(),
                            'content' => $content,
                            'extension' => $extension,
                        ];
                    } elseif ($extension === 'svg') {
                        $extracted['svgs'][] = [
                            'filename' => $file->getFilename(),
                            'content' => $content,
                        ];
                    }
                }
            }

            // Cleanup
            $this->deleteDirectory($tempDir);
            unlink($tempZipFile);

            $this->logger->info('ZIP erfolgreich extrahiert', [
                'json_count' => count($extracted['json']),
                'image_count' => count($extracted['images']),
                'svg_count' => count($extracted['svgs']),
            ]);

            return $extracted;
        } catch (\Exception $e) {
            // Cleanup bei Fehler
            if (file_exists($tempZipFile)) {
                unlink($tempZipFile);
            }
            if (isset($tempDir) && is_dir($tempDir)) {
                $this->deleteDirectory($tempDir);
            }

            $this->logger->error('Fehler beim Extrahieren der ZIP-Datei', [
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Löscht ein Verzeichnis rekursiv
     */
    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $fileinfo) {
            $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
            $todo($fileinfo->getRealPath());
        }

        rmdir($dir);
    }

    /**
     * Findet JSON-Datei für einen bestimmten Order
     */
    public function findOrderJson(array $extracted, string $orderId): ?array
    {
        foreach ($extracted['json'] as $json) {
            if (isset($json['orderId']) && $json['orderId'] === $orderId) {
                return $json;
            }
        }
        return null;
    }
}