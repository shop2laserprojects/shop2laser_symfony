<?php

namespace App\Service;

use App\Entity\FileTransferCredential;
use Exception;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Ftp\FtpConnectionOptions;
use League\Flysystem\WebDAV\WebDAVAdapter;
use Psr\Log\LoggerInterface;
use Sabre\DAV\Client as WebDAVClient;

class FileTransferService
{
    private LoggerInterface $logger;
    private ?Filesystem $filesystem = null;
    private ?FileTransferCredential $credential = null;

    public function __construct(
        LoggerInterface $fileTransferLogger
    ) {
        $this->logger = $fileTransferLogger;
    }

    /**
     * Konfiguriert den Service mit den angegebenen Credentials
     */
    public function setCredential(FileTransferCredential $credential): self
    {
        $this->credential = $credential;
        $this->filesystem = null; // Filesystem zurücksetzen, damit es neu erstellt wird
        return $this;
    }

    /**
     * Erstellt und gibt das Filesystem-Objekt zurück
     */
    public function getFilesystem(): Filesystem
    {
        if ($this->filesystem === null) {
            if ($this->credential === null) {
                throw new InvalidArgumentException('Keine Zugangsdaten angegeben');
            }

            $adapter = $this->createAdapter($this->credential);
            $this->filesystem = new Filesystem($adapter);
        }

        return $this->filesystem;
    }

    /**
     * Erstellt den passenden Adapter basierend auf dem Protokoll
     */
    private function createAdapter(FileTransferCredential $credential): FilesystemAdapter
    {
        $type = strtolower($credential->getType());
        $server = $credential->getServer();
        $username = $credential->getUsername();
        $password = $credential->getPassword();

        switch ($type) {
            case 'webdav':
                return $this->createWebDavAdapter($server, $username, $password);
            case 'ftps':
                return $this->createFtpAdapter($server, $username, $password);
            default:
                throw new InvalidArgumentException("Nicht unterstützter Typ: {$credential->getType()}");
        }
    }

    /**
     * Erstellt einen WebDAV-Adapter
     */
    private function createWebDavAdapter(string $server, string $username, string $password): WebDAVAdapter
    {
        // Stellen Sie sicher, dass die URL mit http:// oder https:// beginnt
        if (!preg_match('/^https?:\/\//', $server)) {
            $server = 'https://' . $server;
        }

        // Stellen Sie sicher, dass die URL mit einem Schrägstrich endet
        if (substr($server, -1) !== '/') {
            $server .= '/';
        }

        $client = new WebDAVClient([
            'baseUri' => $server,
            'userName' => $username,
            'password' => $password,
        ]);

        return new WebDAVAdapter($client);
    }

    /**
     * Erstellt einen FTP-Adapter
     */
    private function createFtpAdapter(string $server, string $username, string $password): FtpAdapter
    {
        // Entferne eventuelles Protokoll-Präfix (ftp://, ftps://)
        $server = preg_replace('/^(ftp|ftps):\/\//', '', $server);

        // Entferne eventuellen Schrägstrich am Ende
        $server = rtrim($server, '/');

        $options = FtpConnectionOptions::fromArray([
            'host' => $server,
            'username' => $username,
            'password' => $password,
            'port' => 21,
            'ssl' => true,
            'passive' => true,
            'timeout' => 30,
        ]);

        return new FtpAdapter($options);
    }

    /**
     * Prüft, ob die Verbindung mit den angegebenen Credentials funktioniert
     */
    public function testConnection(FileTransferCredential $credential): bool
    {
        try {
            $this->setCredential($credential);
            $filesystem = $this->getFilesystem();

            // Versuche, das Stammverzeichnis zu lesen
            $filesystem->listContents('')->toArray();

            $this->logger->info('Verbindungstest erfolgreich', [
                'type' => $credential->getType(),
                'server' => $credential->getServer()
            ]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Verbindungstest fehlgeschlagen: ' . $e->getMessage(), [
                'type' => $credential->getType(),
                'server' => $credential->getServer(),
                'exception' => $e
            ]);

            return false;
        }
    }

    /**
     * Erstellt ein Verzeichnis (und alle übergeordneten Verzeichnisse)
     */
    public function createDirectory(string $path): bool
    {
        try {
            $this->logger->info('Erstelle Verzeichnis', ['path' => $path]);

            $filesystem = $this->getFilesystem();
            $filesystem->createDirectory($path);

            $this->logger->info('Verzeichnis erfolgreich erstellt', ['path' => $path]);

            return true;
        } catch (Exception $e) {
            // Ignoriere Fehler, wenn das Verzeichnis bereits existiert
            if (strpos($e->getMessage(), 'already exists') !== false) {
                $this->logger->info('Verzeichnis existiert bereits', ['path' => $path]);
                return true;
            }

            $this->logger->error('Fehler beim Erstellen des Verzeichnisses: ' . $e->getMessage(), [
                'path' => $path,
                'exception' => $e
            ]);

            return false;
        }
    }

    /**
     * Lädt eine Datei hoch
     */
    public function uploadFile(string $path, string $content): bool
    {
        try {
            $this->logger->info('Lade Datei hoch', ['path' => $path]);

            $filesystem = $this->getFilesystem();
            $filesystem->write($path, $content);

            $this->logger->info('Datei erfolgreich hochgeladen', ['path' => $path]);

            return true;
        } catch (Exception $e) {
            $this->logger->error('Fehler beim Hochladen der Datei: ' . $e->getMessage(), [
                'path' => $path,
                'exception' => $e
            ]);

            return false;
        }
    }

    /**
     * Lädt mehrere Dateien in ein Verzeichnis hoch
     *
     * @param string $directory Das Zielverzeichnis
     * @param array $files Array mit Dateinamen als Schlüssel und Inhalt als Wert
     */
    public function uploadFiles(string $directory, array $files): bool
    {
        $success = true;

        // Stelle sicher, dass das Verzeichnis existiert
        if (!$this->createDirectory($directory)) {
            return false;
        }

        // Lade jede Datei hoch
        foreach ($files as $filename => $content) {
            $path = rtrim($directory, '/') . '/' . $filename;

            if (!$this->uploadFile($path, $content)) {
                $success = false;
                break;
            }
        }

        return $success;
    }
}
