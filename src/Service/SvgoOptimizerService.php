<?php

namespace App\Service;

use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class SvgoOptimizerService
{
    private LoggerInterface $logger;
    private string $projectDir;

    public function __construct(LoggerInterface $logger, string $projectDir)
    {
        $this->logger = $logger;
        $this->projectDir = $projectDir;
    }

    /**
     * Optimiert SVG-Code mit SVGO
     *
     * @param string $svgCode Der zu optimierende SVG-Code
     * @return string Der optimierte SVG-Code
     * @throws Exception Wenn die Optimierung fehlschlägt
     */
    public function optimize(string $svgCode): string
    {
        if (empty($svgCode)) {
            throw new Exception('SVG code cannot be empty');
        }

        // Größenbeschränkung (max 2MB für SVGO)
        if (strlen($svgCode) > 2 * 1024 * 1024) {
            throw new Exception('SVG code is too large for optimization (max 2MB)');
        }

        try {
            // Prüfe ob SVGO verfügbar ist
            if (!$this->isSvgoAvailable()) {
                $this->logger->warning('SVGO is not available, skipping optimization');
                return $svgCode;
            }

            // Erstelle temporäre Dateien
            $inputFile = tempnam(sys_get_temp_dir(), 'svgo_input_') . '.svg';
            $outputFile = tempnam(sys_get_temp_dir(), 'svgo_output_') . '.svg';

            try {
                // Schreibe SVG-Code in temporäre Eingabedatei
                if (file_put_contents($inputFile, $svgCode) === false) {
                    throw new Exception('Failed to write SVG to temporary file');
                }

                // Führe SVGO-Optimierung aus
                $process = new Process([
                    'npx',
                    'svgo',
                    '--config',
                    $this->projectDir . '/svgo.config.js',
                    '--input',
                    $inputFile,
                    '--output',
                    $outputFile,
                    '--quiet'
                ]);

                $process->setTimeout(30); // 30 Sekunden Timeout
                $process->run();

                if (!$process->isSuccessful()) {
                    throw new ProcessFailedException($process);
                }

                // Lese optimierten SVG-Code
                if (!file_exists($outputFile)) {
                    throw new Exception('SVGO did not create output file');
                }

                $optimizedSvg = file_get_contents($outputFile);
                if ($optimizedSvg === false) {
                    throw new Exception('Failed to read optimized SVG from output file');
                }

                // Validiere dass das Ergebnis nicht leer ist
                if (empty(trim($optimizedSvg))) {
                    $this->logger->warning('SVGO returned empty result, using original SVG');
                    return $svgCode;
                }

                $originalSize = strlen($svgCode);
                $optimizedSize = strlen($optimizedSvg);
                $compressionRatio = $originalSize > 0 ? (($originalSize - $optimizedSize) / $originalSize) * 100 : 0;

                $this->logger->info('SVG successfully optimized with SVGO', [
                    'original_size' => $originalSize,
                    'optimized_size' => $optimizedSize,
                    'compression_ratio' => round($compressionRatio, 2) . '%'
                ]);

                return $optimizedSvg;

            } finally {
                // Bereinige temporäre Dateien
                if (file_exists($inputFile)) {
                    unlink($inputFile);
                }
                if (file_exists($outputFile)) {
                    unlink($outputFile);
                }
            }

        } catch (ProcessFailedException $e) {
            $this->logger->error('SVGO process failed', [
                'error' => $e->getMessage(),
                'command' => $e->getProcess()->getCommandLine(),
                'output' => $e->getProcess()->getOutput(),
                'error_output' => $e->getProcess()->getErrorOutput()
            ]);
            
            // Bei Prozess-Fehlern: Originalen SVG-Code zurückgeben
            return $svgCode;

        } catch (Exception $e) {
            $this->logger->error('SVG optimization failed', [
                'error' => $e->getMessage(),
                'svg_preview' => substr($svgCode, 0, 200) . '...'
            ]);
            
            // Bei anderen Fehlern: Originalen SVG-Code zurückgeben
            return $svgCode;
        }
    }

    /**
     * Optimiert eine SVG-Datei direkt
     *
     * @param string $filePath Pfad zur SVG-Datei
     * @return bool True wenn erfolgreich optimiert
     */
    public function optimizeFile(string $filePath): bool
    {
        if (!file_exists($filePath)) {
            throw new Exception("SVG file does not exist: {$filePath}");
        }

        $svgCode = file_get_contents($filePath);
        if ($svgCode === false) {
            throw new Exception("Failed to read SVG file: {$filePath}");
        }

        try {
            $optimizedSvg = $this->optimize($svgCode);
            
            // Schreibe optimierten Code zurück in die Datei
            if (file_put_contents($filePath, $optimizedSvg) === false) {
                throw new Exception("Failed to write optimized SVG to file: {$filePath}");
            }

            return true;

        } catch (Exception $e) {
            $this->logger->error('Failed to optimize SVG file', [
                'file_path' => $filePath,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Prüft ob SVGO verfügbar ist
     */
    private function isSvgoAvailable(): bool
    {
        try {
            $process = new Process(['npx', 'svgo', '--version']);
            $process->setTimeout(10);
            $process->run();

            return $process->isSuccessful();

        } catch (Exception $e) {
            $this->logger->debug('SVGO availability check failed', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Gibt Informationen über die SVGO-Installation zurück
     */
    public function getInfo(): array
    {
        $info = [
            'available' => false,
            'version' => null,
            'config_exists' => file_exists($this->projectDir . '/svgo.config.js')
        ];

        try {
            $process = new Process(['npx', 'svgo', '--version']);
            $process->setTimeout(10);
            $process->run();

            if ($process->isSuccessful()) {
                $info['available'] = true;
                $info['version'] = trim($process->getOutput());
            }

        } catch (Exception $e) {
            // Ignoriere Fehler bei der Versionsprüfung
        }

        return $info;
    }
}
