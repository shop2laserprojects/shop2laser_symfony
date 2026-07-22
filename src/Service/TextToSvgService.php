<?php

namespace App\Service;

use App\Entity\User;
use Psr\Log\LoggerInterface;

class TextToSvgService
{
    private FontService $fontService;
    private LoggerInterface $logger;
    private string $projectDir;
    private string $serverUrl;

    // NEU: Fallback-Fontdefinition
    private string $fallbackFontName = 'Go Noto Kurrent-Regular';
    private string $fallbackFontFile = 'Go Noto Kurrent-Regular.ttf';

    public function __construct(
        FontService $fontService,
        LoggerInterface $logger,
        string $projectDir
    ) {
        $this->fontService = $fontService;
        $this->logger = $logger;
        $this->projectDir = $projectDir;
        $this->serverUrl = $_ENV['TEXT_TO_SVG_SERVER_URL'] ?? 'http://localhost:3000';
    }

    /**
     * Konvertiert Text zu SVG-Pfaden mit exakter Positionierung.
     * Optional: booleanUnion zur Entfernung von Überlappungen (Default true).
     *
     * @param string $text
     * @param string $fontName
     * @param float  $fontSize
     * @param User   $user
     * @param bool   $booleanUnion
     * @return array
     */
    public function convertTextToSvgPath(
        string $text,
        string $fontName,
        float $fontSize,
        User $user,
        bool $booleanUnion = true
    ): array {
        $maxRetries = 2;
        $retryCount = 0;
        $fontPath = null;
        $didFallbackAttempt = false;

        // Hilfsfunktion: Einmalige Anfrage an Node-Server mit gegebenem Font-Pfad
        $requestOnce = function (string $text, string $fontPath, float $fontSize, bool $booleanUnion) {
            $requestData = [
                'text' => $this->sanitizeText($text),
                'fontPath' => $fontPath,
                'fontSize' => $fontSize,
                'booleanUnion' => $booleanUnion,
            ];

            $headers = implode("\r\n", [
                'Content-Type: application/json; charset=utf-8',
                'Accept: application/json',
            ]);

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => $headers,
                    'content' => json_encode($requestData, JSON_UNESCAPED_UNICODE),
                    'timeout' => 5,
                    'ignore_errors' => true,
                ]
            ]);

            $response = @file_get_contents($this->serverUrl . '/convert', false, $context);
            $status = $this->getHttpStatusCode($http_response_header ?? []);
            return [$response, $status];
        };

        while ($retryCount <= $maxRetries) {
            try {
                // Eingaben prüfen
                $this->validateInput($text, $fontName, $fontSize);

                // Primären Font-Pfad
                $fontPath = $this->fontService->getFontPath($fontName, $user);
                $this->validateFontPath($fontPath);

                $this->logger->debug('Text-to-SVG request', [
                    'fontName' => $fontName,
                    'fontPath' => $fontPath,
                    'fontSize' => $fontSize,
                    'booleanUnion' => $booleanUnion,
                ]);

                // 1. Versuch mit gewünschtem Font
                [$response, $status] = $requestOnce($text, $fontPath, $fontSize, $booleanUnion);

                // Netzwerk-/Transportfehler
                if ($response === false && $status === 0) {
                    throw new \RuntimeException('Failed to connect to text-to-svg server');
                }

                $body = (string)$response;
                $result = $body !== '' ? json_decode($body, true) : null;
                $jsonOk = is_array($result);

                // Erfolgsfall (2xx)
                if ($status >= 200 && $status < 300) {
                    if (!$jsonOk) {
                        throw new \RuntimeException('Invalid JSON response from text-to-svg server: ' . json_last_error_msg());
                    }
                    if (isset($result['error'])) {
                        // Inhaltlich fehlerhaft -> später ggf. Fallback-Font versuchen
                        $this->logger->info('Text-to-SVG payload error on primary font', ['error' => $result['error']]);
                    }

                    // Wenn Pfad leer oder BBox 0: Fallback-Font probieren
                    $emptyPath = empty($result['pathData']) || !is_string($result['pathData']);
                    $zeroBox = empty($result['bbox']) || ($result['bbox']['width'] ?? 0) <= 0 || ($result['bbox']['height'] ?? 0) <= 0;

                    if (($emptyPath || $zeroBox) && !$didFallbackAttempt) {
                        $didFallbackAttempt = true;

                        $fallbackPath = $this->resolveFallbackFontPath();
                        if ($fallbackPath) {
                            $this->logger->info('Trying fallback font for text-to-svg', [
                                'fallbackFont' => $this->fallbackFontName,
                                'fallbackPath' => $fallbackPath,
                            ]);

                            [$response2, $status2] = $requestOnce($text, $fallbackPath, $fontSize, $booleanUnion);
                            if (!($response2 === false && $status2 === 0)) {
                                $body2 = (string)$response2;
                                $result2 = $body2 !== '' ? json_decode($body2, true) : null;
                                if (is_array($result2) && empty($result2['error']) && !empty($result2['pathData'])) {
                                    // Erfolg mit Fallback-Font
                                    $result2['usedFallbackFont'] = true;
                                    return $result2;
                                }
                            }
                        }
                    }

                    $this->logger->debug('Text-to-SVG response', [
                        'status' => $status,
                        'hasPath' => is_string($result['pathData'] ?? null) && ($result['pathData'] !== ''),
                        'pathLen' => isset($result['pathData']) ? strlen((string)$result['pathData']) : 0,
                        'error' => $result['error'] ?? null,
                    ]);

                    // Primäres Ergebnis zurückgeben (selbst wenn path leer ist, der Aufrufer hat Fallback-Mechanismen)
                    return $result;
                }

                // 4xx: Kein Retry — aber EINMAL Fallback-Font versuchen
                if ($status >= 400 && $status < 500) {
                    if (!$didFallbackAttempt) {
                        $didFallbackAttempt = true;

                        $fallbackPath = $this->resolveFallbackFontPath();
                        if ($fallbackPath) {
                            $this->logger->info('Client error on primary font, retrying with fallback font', [
                                'status' => $status,
                                'fallbackFont' => $this->fallbackFontName,
                            ]);

                            [$response2, $status2] = $requestOnce($text, $fallbackPath, $fontSize, $booleanUnion);
                            $body2 = (string)$response2;
                            $result2 = $body2 !== '' ? json_decode($body2, true) : null;

                            if ($status2 >= 200 && $status2 < 300 && is_array($result2) && empty($result2['error'])) {
                                $result2['usedFallbackFont'] = true;
                                return $result2;
                            }
                        }
                    }

                    // Dann normaler Text-Fallback (SVG-Text)
                    $errMsg = $this->extractErrorMessage((string)$response, $jsonOk, $result) ?: 'Client error';
                    return $this->buildFallbackResult($text, $fontName, $fontSize, [
                        'type' => 'client_error',
                        'status' => $status,
                        'message' => $errMsg,
                    ]);
                }

                // 5xx: als Fehler behandeln -> Retry/Restart-Logik darunter
                if ($status >= 500) {
                    $errMsg = $this->extractErrorMessage($body, $jsonOk, $result) ?: 'Server error';
                    throw new \RuntimeException('Server returned HTTP ' . $status . ': ' . $errMsg);
                }

                throw new \RuntimeException('Unexpected HTTP status ' . $status);
            } catch (\Exception $e) {
                $retryCount++;

                // Bei Connection-/Netzwerkfehlern: Neustart + Retry
                if ($retryCount <= $maxRetries && $this->isConnectionError($e)) {
                    $this->logger->warning('Text-to-SVG server connection failed, attempting restart', [
                        'attempt' => $retryCount,
                        'maxRetries' => $maxRetries,
                        'error' => $e->getMessage(),
                    ]);

                    $this->attemptServerRestart();
                    sleep(2);
                    continue;
                }

                // Letzter Versuch: falls noch nicht geschehen, Fallback-Font direkt probieren
                if (!$didFallbackAttempt) {
                    $didFallbackAttempt = true;
                    try {
                        $fallbackPath = $this->resolveFallbackFontPath();
                        if ($fallbackPath) {
                            [$response3, $status3] = $requestOnce($text, $fallbackPath, $fontSize, $booleanUnion);
                            if (!($response3 === false && $status3 === 0) && $status3 >= 200 && $status3 < 300) {
                                $result3 = json_decode((string)$response3, true);
                                if (is_array($result3) && empty($result3['error'])) {
                                    $result3['usedFallbackFont'] = true;
                                    return $result3;
                                }
                            }
                        }
                    } catch (\Throwable $ignored) {
                        // Ignorieren und mit SVG-Text-Fallback fortfahren
                    }
                }

                // Kein weiterer Erfolg -> Fallback (SVG-Text)
                $this->logger->error('Text-to-SVG conversion failed after retries, returning fallback', [
                    'text' => $text,
                    'fontName' => $fontName,
                    'fontSize' => $fontSize,
                    'fontPath' => $fontPath ?? 'unknown',
                    'serverUrl' => $this->serverUrl,
                    'retryCount' => $retryCount,
                    'error' => $e->getMessage(),
                ]);

                return $this->buildFallbackResult($text, $fontName, $fontSize, [
                    'type' => 'exception',
                    'message' => $e->getMessage(),
                ]);
            }
        }

        // Sollte nie erreicht werden
        return $this->buildFallbackResult($text, $fontName, $fontSize, [
            'type' => 'unexpected',
            'message' => 'Unexpected error in retry loop',
        ]);
    }

    /**
     * Ermittelt den Pfad zur Fallback-Schrift:
     * - zuerst über FontService anhand des Namens,
     * - andernfalls direkt aus assets/fonts/Go Noto Kurrent-Regular.ttf.
     */
    private function resolveFallbackFontPath(): ?string
    {
        // 1) Über FontService versuchen (falls dort registriert)
        try {
            $path = $this->fontService->getFontPath($this->fallbackFontName, null);
            if ($path && file_exists($path)) {
                $this->validateFontPath($path);
                return $path;
            }
        } catch (\Throwable $e) {
            // Ignorieren, wir versuchen Variante 2
        }

        // 2) Direktpfad unter assets/fonts
        $direct = $this->projectDir . '/assets/fonts/' . $this->fallbackFontFile;
        if (file_exists($direct)) {
            $this->validateFontPath($direct);
            return $direct;
        }

        $this->logger->warning('Fallback font not found', [
            'name' => $this->fallbackFontName,
            'expectedPath' => $direct,
        ]);
        return null;
    }

    /**
     * Konvertiert mehrzeiligen Text zu SVG-Pfaden mit automatischer Skalierung
     * 
     * @param string $text Mehrzeiliger Text (mit \n)
     * @param string $fontName Schriftart
     * @param float $initialFontSize Anfangs-Schriftgröße
     * @param float $availableWidth Verfügbare Breite
     * @param float $availableHeight Verfügbare Höhe
     * @param float $minFontSize Minimale Schriftgröße
     * @param User|null $user Benutzer
     * @param bool $booleanUnion Boolean-Union für Pfade
     * @param float $lineHeightFactor Zeilenabstand-Faktor (z.B. 1.2 = 120%)
     * @return array ['lines' => [...], 'fontSize' => float, 'totalHeight' => float, 'maxWidth' => float]
     */
    public function convertMultiLineTextToSvgPaths(
        string $text,
        string $fontName,
        float $initialFontSize,
        float $availableWidth,
        float $availableHeight,
        float $minFontSize = 1,
        ?User $user = null,
        bool $booleanUnion = true,
        float $lineHeightFactor = 1.2
    ): array {
        // Text bei \n splitten
        $lines = explode("\n", $text);
        $lines = array_map('trim', $lines); // Jede Zeile trimmen
        $lines = array_filter($lines, fn($line) => $line !== ''); // Leere Zeilen entfernen
        
        if (empty($lines)) {
            return [
                'lines' => [],
                'fontSize' => $initialFontSize,
                'totalHeight' => 0,
                'maxWidth' => 0,
            ];
        }
        
        // Schritt 1: Erste Messung mit initialer Schriftgröße für alle Zeilen
        $lineResults = [];
        $maxWidth = 0;
        
        foreach ($lines as $line) {
            $result = $this->convertTextToSvgPath($line, $fontName, $initialFontSize, $user, $booleanUnion);
            $lineResults[] = $result;
            $maxWidth = max($maxWidth, $result['bbox']['width']);
        }
        
        // Schritt 2: Berechne benötigte Gesamthöhe mit Line-Height
        $lineCount = count($lines);
        $singleLineHeight = $lineResults[0]['bbox']['height'];
        $lineSpacing = $singleLineHeight * $lineHeightFactor;
        $totalHeight = ($lineCount - 1) * $lineSpacing + $singleLineHeight;
        
        // Schritt 3: Skalierungsfaktor berechnen (basierend auf Breite UND Höhe)
        $scaleW = $availableWidth / max($maxWidth, 0.001);
        $scaleH = $availableHeight / max($totalHeight, 0.001);
        $scale = min($scaleW, $scaleH, 1.0);
        
        $fontSize = max($initialFontSize * $scale, $minFontSize);
        $fontSize = round($fontSize, 1);
        
        // Debug-Info
        $this->logger->debug('Multi-Line Font Size Calculation', [
            'initialFontSize' => $initialFontSize,
            'maxWidth' => $maxWidth,
            'totalHeight' => $totalHeight,
            'availableWidth' => $availableWidth,
            'availableHeight' => $availableHeight,
            'scaleW' => $scaleW,
            'scaleH' => $scaleH,
            'scale' => $scale,
            'finalFontSize' => $fontSize,
        ]);
        
        // Schritt 4: Wenn Schriftgröße geändert wurde, alle Zeilen neu konvertieren
        if (abs($fontSize - $initialFontSize) > 0.1) {
            $lineResults = [];
            $maxWidth = 0;
            
            foreach ($lines as $line) {
                $result = $this->convertTextToSvgPath($line, $fontName, $fontSize, $user, $booleanUnion);
                $lineResults[] = $result;
                $maxWidth = max($maxWidth, $result['bbox']['width']);
            }
            
            // Höhe neu berechnen mit finaler Schriftgröße
            $singleLineHeight = $lineResults[0]['bbox']['height'];
            $lineSpacing = $singleLineHeight * $lineHeightFactor;
            $totalHeight = ($lineCount - 1) * $lineSpacing + $singleLineHeight;
        }
        
        return [
            'lines' => $lineResults,
            'fontSize' => $fontSize,
            'totalHeight' => $totalHeight,
            'maxWidth' => $maxWidth,
            'lineSpacing' => $lineSpacing,
            'lineHeightFactor' => $lineHeightFactor,
        ];
    }

    /**
     * Berechnet die optimale Schriftgröße für SVG-Pfade.
     * Funktioniert auch mit Fallback-Ergebnissen (nutzt geschätzte BBox).
     *
     * @param string $text Der Text
     * @param string $fontName Schriftart
     * @param float $initialFontSize Anfangs-Schriftgröße
     * @param float $availableWidth Verfügbare Breite
     * @param float|null $availableHeight Verfügbare Höhe
     * @param float $minFontSize Minimale Schriftgröße
     * @param User|null $user Benutzer
     * @param bool $booleanUnion Ob Pfad-Überlappungen per Boolean-Union entfernt werden sollen (Standard: true)
     * @return array Array mit fontSize und Positionierungsdaten
     */
    public function calculateFittingSvgFontSize(
        string $text,
        string $fontName,
        float $initialFontSize,
        float $availableWidth,
        ?float $availableHeight = null,
        float $minFontSize = 1,
        ?User $user = null,
        bool $booleanUnion = true
    ): array {
        // Erste Messung mit der initialen Schriftgröße
        $result = $this->convertTextToSvgPath($text, $fontName, $initialFontSize, $user, $booleanUnion);

        // 1) Frühzeitiger Exit: leerer Text
        if ($text === null || $text === '') {
            return [
                'fontSize' => (float)$initialFontSize,
                'bbox' => ['width' => 0.0, 'height' => 0.0],
                'pathData' => null,
            ];
        }

        // 2) Eingaben absichern
        $EPS = 0.001; // 1 µm in mm – klein genug, um Layout nicht zu beeinflussen
        $availableWidth = max((float)$availableWidth, $EPS);
        $availableHeight = max((float)$availableHeight, $EPS);
        $initialFontSize = max((float)$initialFontSize, $EPS);
        $minFontSize = isset($minFontSize) ? max((float)$minFontSize, $EPS) : $EPS;

        // 3) Optionaler Helper für sichere Division
        $safeDiv = static function (float $a, float $b) use ($EPS): float {
            return $a / max($b, $EPS);
        };

        // 4) ... Messung/Erzeugung des Pfades + BBox erfolgt hier ...
        // $bbox = ['width' => ..., 'height' => ...];

        $bboxWidth = isset($result['bbox']['width']) ? (float)$result['bbox']['width'] : 0.0;
        $bboxHeight = isset($result['bbox']['height']) ? (float)$result['bbox']['height'] : 0.0;
        $pathData = $result['pathData'] ?? null;

        // 5) Wenn BBox 0 ist: entweder kein darstellbarer Text (z. B. nur Whitespaces)
        //    oder Mess-/Fontproblem. Variante A: früh zurückgeben.
        if ($bboxWidth <= 0.0 || $bboxHeight <= 0.0) {
            return [
                'fontSize' => (float)$initialFontSize,
                'bbox' => ['width' => 0.0, 'height' => 0.0],
                'pathData' => $pathData ?? null,
            ];
        }

        // 6) Skalierungen nur mit abgesicherten Werten berechnen
        $scaleX = $safeDiv($availableWidth, $bboxWidth);
        $scaleY = $safeDiv($availableHeight, $bboxHeight);
        $scale = min($scaleX, $scaleY);

        // 7) Falls später erneut BBox-basiert geteilt wird (z. B. während Iteration/Refit),
        //    immer die safeDiv-Variante oder max($value, $EPS) verwenden.

        // 8) Am Ende sicherstellen, dass fontSize niemals 0 wird
        $computedFontSize = $initialFontSize * $scale;
        $fontSize = max($minFontSize, (float)$computedFontSize);
        $fontSize = round($fontSize, 1);

        // Erste Messung mit der initialen Schriftgröße

        $textWidth = $result['bbox']['width'];
        $textHeight = $result['bbox']['height'];

        $scaleW = $availableWidth / $textWidth;
        $scaleH = $availableHeight !== null ? $availableHeight / $textHeight : $scaleW;

        $marginFactor = 1; // exakte Pfade / Fallback: knapp rechnen
        $scale = min($scaleW, $scaleH, 1) * $marginFactor;
        $fontSize = max($initialFontSize * $scale, $minFontSize);
        $fontSize = round($fontSize, 1);

        // Wenn sich die Schriftgröße geändert hat, neu berechnen (auch Fallback-fähig)
        if (abs($fontSize - $initialFontSize) > 0.1) {
            $result = $this->convertTextToSvgPath($text, $fontName, $fontSize, $user, $booleanUnion);
        }

        return [
            'fontSize' => $fontSize,
            'pathData' => $result['pathData'],
            'bbox' => $result['bbox'],
            'metrics' => $result['metrics'],
            'centerY' => $result['centerY'],
            // Bei Fallback zusätzlich nützlich:
            'fallback' => $result['fallback'] ?? false,
            'svgText' => $result['svgText'] ?? null,
            'error' => $result['error'] ?? null,
        ];
    }

    /**
     * Berechnet die Y-Position für verschiedene vertikale Ausrichtungen
     * 
     * Vereinfachte Logik basierend nur auf der Bounding Box:
     * - Der text-to-svg-server gibt uns Pfade mit Baseline bei y=0
     * - Die bbox beschreibt die exakte Position und Größe des Pfads
     * - Wir verschieben den Pfad einfach so, dass er in der gewünschten Position liegt
     *
     * @param array $svgData SVG-Daten vom convertTextToSvgPath (muss 'bbox' enthalten)
     * @param float $baseY Basis Y-Position (oberer Rand der verfügbaren Box)
     * @param float $availableHeight Verfügbare Höhe
     * @param string $verticalAlignment Vertikale Ausrichtung (top, middle, bottom)
     * @return float Berechnete Y-Position (Baseline-Position für den Pfad)
     */
    public function calculateVerticalPosition(
        array $svgData,
        float $baseY,
        float $availableHeight,
        string $verticalAlignment = 'top'
    ): float {
        $bbox = $svgData['bbox'];

        switch ($verticalAlignment) {
            case 'top':
                // Pfad oben in der Box positionieren
                // bbox['y'] ist negativ (weil Pfad über der Baseline liegt)
                // Wir verschieben so, dass der obere Rand des Pfads bei baseY liegt
                return $baseY - $bbox['y'];

            case 'middle':
                // Pfad vertikal zentrieren
                // Mitte der verfügbaren Box
                $boxCenter = $baseY + ($availableHeight / 2);
                // Mitte des Text-Pfads (relativ zur Baseline)
                $textCenter = $bbox['y'] + ($bbox['height'] / 2);
                // Verschiebe die Baseline so, dass die Mitten übereinstimmen
                return $boxCenter - $textCenter;

            case 'bottom':
                // Pfad unten in der Box positionieren
                // Wir verschieben so, dass der untere Rand des Pfads am unteren Rand der Box liegt
                return $baseY + $availableHeight - ($bbox['y'] + $bbox['height']);

            default:
                return $baseY - $bbox['y'];
        }
    }

    /**
     * Validiert Eingabeparameter auf Sicherheit
     */
    private function validateInput(string $text, string $fontName, float $fontSize): void
    {
        if (strlen($text) > 1000) {
            throw new \InvalidArgumentException('Text too long (max 1000 characters)');
        }

        if (trim($text) === '') {
            throw new \InvalidArgumentException('Text cannot be empty');
        }

        // Erlaubt Unicode-Buchstaben/Ziffern, Leerzeichen sowie . _ - (robuster für Spezialfontnamen)
        if (!preg_match('/^[\p{L}\p{N}\s._\-]+$/u', $fontName)) {
            throw new \InvalidArgumentException('Invalid font name format: ' . $fontName);
        }

        if ($fontSize < 1 || $fontSize > 500) {
            throw new \InvalidArgumentException('Font size must be between 1 and 500');
        }
    }


    /**
     * Sanitisiert Text für sichere Übergabe an Node.js
     */
    private function sanitizeText(string $text, bool $preserveNewlines = false): string
    {
        // Null-Bytes entfernen
        $text = str_replace(["\0"], '', $text);

        // Zeilenumbrüche normalisieren (alle zu \n)
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // Wenn keine Mehrzeilen-Unterstützung gewünscht, durch Leerzeichen ersetzen
        if (!$preserveNewlines) {
            $text = str_replace("\n", ' ', $text);
        }

        // Gültiges UTF-8 sicherstellen
        if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        return $text;
    }

    /**
     * Validiert Font-Pfad auf Sicherheit
     */
    private function validateFontPath(string $fontPath): void
    {
        if (!file_exists($fontPath)) {
            throw new \InvalidArgumentException('Font file does not exist');
        }

        $realPath = realpath($fontPath);

        $possibleBasePaths = [
            realpath($this->projectDir . '/assets/fonts'),
            realpath($this->projectDir . '/public/assets/fonts'),
            realpath($this->projectDir . '/var/uploads/fonts'),
            realpath($_SERVER['DOCUMENT_ROOT'] . '/assets/fonts'),
            realpath($_SERVER['DOCUMENT_ROOT'] . '/var/uploads/fonts'),
            realpath(dirname($_SERVER['SCRIPT_FILENAME']) . '/assets/fonts'),
            realpath(dirname($_SERVER['SCRIPT_FILENAME']) . '/var/uploads/fonts'),
        ];

        $possibleBasePaths = array_filter($possibleBasePaths);

        $isAllowed = false;
        foreach ($possibleBasePaths as $allowedBasePath) {
            if ($realPath && str_starts_with($realPath, $allowedBasePath)) {
                $isAllowed = true;
                break;
            }
        }

        $this->logger->debug('Font path validation', [
            'fontPath' => $fontPath,
            'realPath' => $realPath,
            'projectDir' => $this->projectDir,
            'possibleBasePaths' => $possibleBasePaths,
            'isAllowed' => $isAllowed,
        ]);

        if (!$isAllowed) {
            throw new \InvalidArgumentException(
                'Font path outside allowed directory. ' .
                'Real path: ' . ($realPath ?: 'null') . ', ' .
                'Allowed bases: ' . implode(', ', $possibleBasePaths)
            );
        }

        $extension = strtolower(pathinfo($fontPath, PATHINFO_EXTENSION));
        if (!in_array($extension, ['ttf', 'otf', 'woff', 'woff2'], true)) {
            throw new \InvalidArgumentException('Invalid font file type');
        }

        $fileSize = filesize($fontPath);
        if ($fileSize > 20 * 1024 * 1024) {
            throw new \InvalidArgumentException('Font file too large (max 20MB)');
        }

        $this->validateFontHeader($fontPath, $extension);
    }

    /**
     * Validiert Font-Header gegen bekannte Magic Bytes
     */
    private function validateFontHeader(string $fontPath, string $extension): void
    {
        $handle = fopen($fontPath, 'rb');
        if (!$handle) {
            throw new \InvalidArgumentException('Cannot read font file');
        }

        $header = fread($handle, 12);
        fclose($handle);

        if (strlen($header) < 4) {
            throw new \InvalidArgumentException('Invalid font file: too small');
        }

        $magicBytes = substr($header, 0, 4);

        switch ($extension) {
            case 'ttf':
                if (!in_array($magicBytes, ["\x00\x01\x00\x00", "true", "typ1"], true)) {
                    throw new \InvalidArgumentException('Invalid TTF font file');
                }
                break;
            case 'otf':
                if ($magicBytes !== 'OTTO') {
                    throw new \InvalidArgumentException('Invalid OTF font file');
                }
                break;
            case 'woff':
                if ($magicBytes !== 'wOFF') {
                    throw new \InvalidArgumentException('Invalid WOFF font file');
                }
                break;
            case 'woff2':
                if ($magicBytes !== 'wOF2') {
                    throw new \InvalidArgumentException('Invalid WOFF2 font file');
                }
                break;
        }
    }

    /**
     * Prüft ob es sich um einen Connection-Fehler handelt
     */
    private function isConnectionError(\Exception $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'failed to connect') ||
            str_contains($message, 'connection refused') ||
            str_contains($message, 'connection timed out') ||
            str_contains($message, 'network is unreachable') ||
            str_contains($message, 'no route to host') ||
            str_contains($message, 'connection reset');
    }

    /**
     * Versucht den Text-to-SVG Server über PM2 zu starten/neustarten
     */
    private function attemptServerRestart(): void
    {
        try {
            $pm2Env = [
                'PM2_HOME' => (getenv('HOME') ?: '/var/www') . '/.pm2',
                'HOME' => getenv('HOME') ?: '/var/www',
                'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            ];

            $listOutput = $this->executeWithEnv('pm2 list 2>/dev/null | grep text-to-svg-server', $pm2Env);

            if (empty($listOutput)) {
                $this->logger->info('Text-to-SVG server not found in PM2, starting...');
                $startCommand = 'cd ' . escapeshellarg($this->projectDir) . ' && pm2 start ecosystem.config.js 2>&1';
                $startOutput = $this->executeWithEnv($startCommand, $pm2Env);
                $this->logger->info('PM2 start output', ['output' => $startOutput]);

                $this->executeWithEnv('pm2 save 2>/dev/null', $pm2Env);
            } else {
                $this->logger->info('Text-to-SVG server found in PM2, restarting...');
                $restartOutput = $this->executeWithEnv('pm2 restart text-to-svg-server 2>&1', $pm2Env);
                $this->logger->info('PM2 restart output', ['output' => $restartOutput]);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to restart text-to-svg server via PM2', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Führt einen Befehl mit spezifischen Umgebungsvariablen aus
     */
    private function executeWithEnv(string $command, array $env): string
    {
        $descriptorspec = [
            0 => ['pipe', 'r'],  // stdin
            1 => ['pipe', 'w'],  // stdout
            2 => ['pipe', 'w'],  // stderr
        ];

        $environment = array_merge($_ENV, $env);

        $process = proc_open($command, $descriptorspec, $pipes, null, $environment);

        if (is_resource($process)) {
            fclose($pipes[0]); // stdin

            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);

            $error = stream_get_contents($pipes[2]);
            fclose($pipes[2]);

            $return_value = proc_close($process);

            if (!empty($error)) {
                $output .= "\n" . $error;
            }

            return $output;
        }

        return '';
    }

    /**
     * HTTP-Statuscode aus Headern extrahieren
     */
    private function getHttpStatusCode(array $headers): int
    {
        if (empty($headers) || !isset($headers[0])) {
            return 0;
        }
        // Beispiel: "HTTP/1.1 404 Not Found" oder "HTTP/2 200"
        if (preg_match('#HTTP/\S+\s+(\d{3})#', $headers[0], $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    /**
     * Extrahiert eine Fehlermeldung aus dem Response-Body
     */
    private function extractErrorMessage(string $body, bool $jsonOk, ?array $decoded): ?string
    {
        if ($jsonOk && is_array($decoded)) {
            if (!empty($decoded['error']) && is_string($decoded['error'])) {
                return $decoded['error'];
            }
            if (!empty($decoded['message']) && is_string($decoded['message'])) {
                return $decoded['message'];
            }
        }
        $trimmed = trim($body);
        return $trimmed !== '' ? mb_strimwidth($trimmed, 0, 500, '…', 'UTF-8') : null;
    }

    /**
     * Robuster Fallback: SVG-Text statt Pfade, inklusive geschätzter Metriken/BBox
     */
    private function buildFallbackResult(string $text, string $fontName, float $fontSize, array $errorInfo = []): array
    {
        $text = (string) $text;

        // Länge sicher bestimmen; minimal 1
        $len = $this->safeTextLength($text);
        if ($len <= 0) {
            $len = 1;
        }

        $approxWidth = max(1.0, $len * $fontSize * 0.6);

        $ascender = round($fontSize * 0.8, 2);
        $descender = round(-$fontSize * 0.2, 2);
        $height = round(($ascender - $descender), 2);

        $bbox = [
            'x' => 0.0,
            'y' => -$ascender,
            'width' => round($approxWidth, 2),
            'height' => $height,
        ];

        $metrics = [
            'ascender' => $ascender,
            'descender' => $descender,
        ];

        $centerY = $bbox['y'] + ($bbox['height'] / 2.0);

        $escapedText = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $svgText = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%s" height="%s"><text x="0" y="%s" font-family="%s" font-size="%s">%s</text></svg>',
            $bbox['width'],
            $bbox['height'],
            $ascender,
            htmlspecialchars($fontName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $fontSize,
            $escapedText
        );

        return [
            'fallback' => true,
            'error' => $errorInfo,
            // WICHTIG: null statt [] -> Renderer erkennen „kein Pfad“
            'pathData' => null,
            'bbox' => $bbox,
            'metrics' => $metrics,
            'centerY' => $centerY,
            'svgText' => $svgText,
        ];
    }

    /**
     * Multibyte-/Graphem-sichere Längenbestimmung – niemals null zurückgeben
     */
    private function safeTextLength(string $text): int
    {
        // 1) Grapheme-Cluster zählen (beste Genauigkeit)
        if (function_exists('grapheme_strlen')) {
            $len = @grapheme_strlen($text);
            if (is_int($len) && $len >= 0) {
                return $len;
            }
        }

        // 2) PCRE-Grapheme (falls verfügbar)
        $matchCount = @preg_match_all('/\X/u', $text, $m);
        if (is_int($matchCount) && $matchCount >= 0) {
            return $matchCount;
        }

        // 3) Multibyte-Zeichen zählen
        if (function_exists('mb_strlen')) {
            return (int) mb_strlen($text, 'UTF-8');
        }

        // 4) Fallback: Byte-Länge
        return (int) strlen($text);
    }

}
