<?php

namespace App\Service;

use App\Entity\OrderImportCredential;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Ftp\FtpConnectionOptions;
use League\Flysystem\WebDAV\WebDAVAdapter;
use Psr\Log\LoggerInterface;
use Sabre\DAV\Client;

/**
 * Service für File Transfer (FTP/WebDAV) Downloads und Management
 */
class FileTransferImportService
{
    public function __construct(
        private EncryptionService $encryptionService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Erstellt Filesystem-Adapter für FTP oder WebDAV
     */
    public function createFilesystem(OrderImportCredential $credential): FilesystemOperator
    {
        $password = $this->encryptionService->decrypt($credential->getEncryptedPassword());

        if ($credential->getType() === 'ftps') {
            $options = FtpConnectionOptions::fromArray([
                'host' => $credential->getServer(),
                'username' => $credential->getUsername(),
                'password' => $password,
                'port' => 21,
                'ssl' => true,
                'timeout' => 30,
                'utf8' => true,
                'passive' => true,
                'transferMode' => FTP_BINARY,
            ]);

            $adapter = new FtpAdapter($options);
        } else {
            // WebDAV
            // URL-encode den Server-Pfad, um Leerzeichen und Sonderzeichen korrekt zu handhaben
            $serverUrl = $credential->getServer();

            // Parse URL und encode Pfad-Komponente
            $parsedUrl = parse_url($serverUrl);
            $encodedPath = '';
            if (isset($parsedUrl['path'])) {
                // Encode jedes Pfad-Segment einzeln (filtere leere Segmente)
                $pathSegments = explode('/', $parsedUrl['path']);
                $encodedSegments = array_map(function ($segment) {
                    return $segment === '' ? '' : rawurlencode($segment);
                }, $pathSegments);
                $encodedPath = implode('/', $encodedSegments);
            }

            // Rekonstruiere URL mit encodiertem Pfad
            $baseUri = ($parsedUrl['scheme'] ?? 'https') . '://' . ($parsedUrl['host'] ?? '');
            if (!empty($encodedPath)) {
                $baseUri .= $encodedPath;
            }

            // Stelle sicher, dass baseUri mit trailing slash endet für WebDAV
            if (!str_ends_with($baseUri, '/')) {
                $baseUri .= '/';
            }

            $this->logger->info('WebDAV Connection', [
                'original_server' => $serverUrl,
                'encoded_baseUri' => $baseUri,
            ]);

            $settings = [
                'baseUri' => $baseUri,
                'userName' => $credential->getUsername(),
                'password' => $password,
            ];

            $client = new Client($settings);
            $adapter = new WebDAVAdapter($client);
        }

        return new Filesystem($adapter);
    }

    /**
     * Listet alle ZIP-Dateien im Import-Path (rekursiv)
     *
     * Unterstützt verschachtelte Ordnerstrukturen wie:
     * 02.2026/09.02.2026/order.zip
     *
     * Verwendet direkt Sabre\DAV\Client für WebDAV (Flysystem hat Bugs)
     */
    public function listZipFiles(OrderImportCredential $credential): array
    {
        try {
            if ($credential->getType() === 'webdav') {
                return $this->listZipFilesWebDAV($credential);
            }

            // FTP
            $filesystem = $this->createFilesystem($credential);
            $importPath = $credential->getImportPath();

            $files = [];
            $listing = $filesystem->listContents($importPath, true);

            foreach ($listing as $item) {
                if ($item->isFile() && str_ends_with(strtolower($item->path()), '.zip')) {
                    $files[] = $item->path();
                }
            }

            $this->logger->info('ZIP-Dateien gefunden', [
                'credential' => $credential->getUuid(),
                'count' => count($files),
                'import_path' => $importPath,
            ]);

            return $files;
        } catch (\Exception $e) {
            $this->logger->error('Fehler beim Auflisten der ZIP-Dateien', [
                'credential' => $credential->getUuid(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Listet ZIP-Dateien via WebDAV (direkt mit Sabre\DAV\Client, ohne Flysystem)
     */
    private function listZipFilesWebDAV(OrderImportCredential $credential): array
    {
        $password = $this->encryptionService->decrypt($credential->getEncryptedPassword());
        $serverUrl = $credential->getServer();

        // Parse URL und encode Pfad
        $parsedUrl = parse_url($serverUrl);
        $encodedPath = '';
        if (isset($parsedUrl['path'])) {
            $pathSegments = explode('/', $parsedUrl['path']);
            $encodedSegments = array_map(function ($segment) {
                return $segment === '' ? '' : rawurlencode($segment);
            }, $pathSegments);
            $encodedPath = implode('/', $encodedSegments);
        }

        $baseUri = ($parsedUrl['scheme'] ?? 'https') . '://' . ($parsedUrl['host'] ?? '');
        if (!empty($encodedPath)) {
            $baseUri .= $encodedPath;
        }

        if (!str_ends_with($baseUri, '/')) {
            $baseUri .= '/';
        }

        $settings = [
            'baseUri' => $baseUri,
            'userName' => $credential->getUsername(),
            'password' => $password,
        ];

        $client = new Client($settings);

        // HiDrive erlaubt kein depth="infinity", daher iterieren wir manuell
        // Struktur: 02.2026/09.02.2026/*.zip (Monat/Tag/Dateien)

        $files = [];

        // 1. Liste Monat-Ordner (depth=1)
        $monthFolders = $client->propFind('', [
            '{DAV:}resourcetype',
        ], 1);

        foreach ($monthFolders as $monthPath => $monthProps) {
            $isDirectory = isset($monthProps['{DAV:}resourcetype']) &&
                $monthProps['{DAV:}resourcetype']->is('{DAV:}collection');

            if (!$isDirectory) {
                continue; // Skip files in root
            }

            // Extrahiere nur den Dateinamen/Ordnernamen (letztes Pfad-Segment)
            $pathParts = explode('/', rtrim($monthPath, '/'));
            $folderName = end($pathParts);

            if (empty($folderName) || in_array($folderName, ['.DS_Store', '._.DS_Store'])) {
                continue; // Skip root and .DS_Store
            }

            $relativePath = $folderName;

            // 2. Liste Tag-Ordner im Monat-Ordner (depth=1)
            try {
                $dayFolders = $client->propFind($relativePath, [
                    '{DAV:}resourcetype',
                ], 1);

                foreach ($dayFolders as $dayPath => $dayProps) {
                    $isDayDirectory = isset($dayProps['{DAV:}resourcetype']) &&
                        $dayProps['{DAV:}resourcetype']->is('{DAV:}collection');

                    if (!$isDayDirectory) {
                        continue; // Skip files in month folder
                    }

                    // Extrahiere nur den Tag-Ordnernamen (letztes Pfad-Segment)
                    $dayPathParts = explode('/', rtrim($dayPath, '/'));
                    $dayFolderName = end($dayPathParts);

                    if (empty($dayFolderName) || $dayFolderName === $relativePath) {
                        continue; // Skip self
                    }

                    // Vollständiger relativer Pfad: Monat/Tag
                    $fullDayPath = $relativePath . '/' . $dayFolderName;

                    // 3. Liste ZIP-Dateien im Tag-Ordner
                    try {
                        $zipFiles = $client->propFind($fullDayPath, [
                            '{DAV:}getcontenttype',
                            '{DAV:}resourcetype',
                        ], 1);

                        foreach ($zipFiles as $zipPath => $zipProps) {
                            $isZipDirectory = isset($zipProps['{DAV:}resourcetype']) &&
                                $zipProps['{DAV:}resourcetype']->is('{DAV:}collection');

                            if (!$isZipDirectory && str_ends_with(strtolower($zipPath), '.zip')) {
                                // Extrahiere nur den Dateinamen
                                $zipPathParts = explode('/', rtrim($zipPath, '/'));
                                $zipFileName = end($zipPathParts);

                                // Ignoriere macOS Ressource-Fork-Dateien (._*)
                                if (str_starts_with($zipFileName, '._')) {
                                    continue;
                                }

                                // Vollständiger relativer Pfad: Monat/Tag/Datei
                                $files[] = $fullDayPath . '/' . $zipFileName;
                            }
                        }
                    } catch (\Exception $e) {
                        $this->logger->warning('Fehler beim Lesen des Tag-Ordners', [
                            'path' => $fullDayPath,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            } catch (\Exception $e) {
                $this->logger->warning('Fehler beim Lesen des Monat-Ordners', [
                    'path' => $relativePath,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->logger->info('ZIP-Dateien gefunden (WebDAV)', [
            'credential' => $credential->getUuid(),
            'count' => count($files),
            'base_uri' => $baseUri,
        ]);

        return $files;
    }

    /**
     * Lädt eine Datei herunter und gibt den Inhalt zurück
     */
    public function downloadFile(OrderImportCredential $credential, string $filePath): string
    {
        try {
            $filesystem = $this->createFilesystem($credential);
            return $filesystem->read($filePath);
        } catch (\Exception $e) {
            $this->logger->error('Fehler beim Download der Datei', [
                'credential' => $credential->getUuid(),
                'file' => $filePath,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Verschiebt eine Datei in den Processed-Ordner (behält Ordnerstruktur bei)
     */
    public function moveToProcessed(OrderImportCredential $credential, string $filePath): void
    {
        try {
            $filesystem = $this->createFilesystem($credential);
            // Behalte die vollständige Ordnerstruktur bei
            $targetPath = rtrim($credential->getProcessedPath(), '/') . '/' . $filePath;

            // Erstelle Zielordner, falls nicht vorhanden
            $targetDirectory = dirname($targetPath);
            if (!$filesystem->directoryExists($targetDirectory)) {
                $filesystem->createDirectory($targetDirectory);
            }

            $filesystem->move($filePath, $targetPath);

            $this->logger->info('Datei in Processed verschoben', [
                'credential' => $credential->getUuid(),
                'from' => $filePath,
                'to' => $targetPath,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Fehler beim Verschieben der Datei', [
                'credential' => $credential->getUuid(),
                'file' => $filePath,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Verschiebt eine Datei in den Failed-Ordner (behält Ordnerstruktur bei)
     */
    public function moveToFailed(OrderImportCredential $credential, string $filePath): void
    {
        try {
            $filesystem = $this->createFilesystem($credential);
            // Behalte die vollständige Ordnerstruktur bei
            $targetPath = rtrim($credential->getFailedPath(), '/') . '/' . $filePath;

            // Erstelle Zielordner, falls nicht vorhanden
            $targetDirectory = dirname($targetPath);
            if (!$filesystem->directoryExists($targetDirectory)) {
                $filesystem->createDirectory($targetDirectory);
            }

            $filesystem->move($filePath, $targetPath);

            $this->logger->error('Datei in Failed verschoben', [
                'credential' => $credential->getUuid(),
                'from' => $filePath,
                'to' => $targetPath,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Fehler beim Verschieben der Datei in Failed', [
                'credential' => $credential->getUuid(),
                'file' => $filePath,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}