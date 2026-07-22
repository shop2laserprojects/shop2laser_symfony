<?php

namespace App\Service;

use Psr\Log\LoggerInterface;

class SvgTextConverterService
{
    private LoggerInterface $logger;
    private string $serverUrl;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
        $this->serverUrl = $_ENV['TEXT_TO_SVG_SERVER_URL'] ?? 'http://localhost:3000';
    }

    /**
     * Konvertiert Text-Elemente in einem SVG zu Pfaden
     *
     * @param string $svgContent Der SVG-Inhalt
     * @return string Der modifizierte SVG-Inhalt mit Pfaden statt Text-Elementen
     */
    public function convertSvgTextToPaths(string $svgContent): string
    {
        // Prüfe ob SVG Text-Elemente enthält
        if (!$this->hasTextElements($svgContent)) {
            return $svgContent;
        }

        try {
            $requestData = [
                'svgContent' => $svgContent
            ];

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\n",
                    'content' => json_encode($requestData),
                    'timeout' => 5,
                    'ignore_errors' => true
                ]
            ]);

            $response = @file_get_contents($this->serverUrl . '/convert-svg', false, $context);

            if ($response === false) {
                $this->logger->warning('Failed to connect to text-to-svg server for SVG conversion');
                return $svgContent;
            }

            $result = json_decode($response, true);

            if (!is_array($result) || !isset($result['svgContent'])) {
                $this->logger->warning('Invalid response from text-to-svg server for SVG conversion');
                return $svgContent;
            }

            if ($result['converted'] && $result['textCount'] > 0) {
                $this->logger->info('Successfully converted SVG text elements to paths', [
                    'textCount' => $result['textCount']
                ]);
            }

            return $result['svgContent'];
        } catch (\Exception $e) {
            $this->logger->error('Error converting SVG text to paths', [
                'error' => $e->getMessage()
            ]);
            return $svgContent;
        }
    }

    /**
     * Prüft ob ein SVG Text-Elemente enthält
     *
     * @param string $svgContent
     * @return bool
     */
    private function hasTextElements(string $svgContent): bool
    {
        // Einfache Prüfung mit String-Suche
        return strpos($svgContent, '<text') !== false;
    }
}
