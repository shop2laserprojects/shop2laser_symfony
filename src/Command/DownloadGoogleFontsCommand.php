<?php

namespace App\Command;

use App\Data\GoogleFontsList;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(
    name: 'fonts:download-google-fonts',
    description: 'Downloads all Google Fonts for local hosting (GDPR compliance)',
)]
class DownloadGoogleFontsCommand extends Command
{
    private HttpClientInterface $httpClient;
    private string $fontsDir;

    public function __construct()
    {
        parent::__construct();
        $this->httpClient = HttpClient::create();
        $this->fontsDir = __DIR__ . '/../../assets/fonts/';
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Google Fonts Downloader');
        $io->info('Downloading Google Fonts for local hosting (GDPR compliance)');

        // Ensure fonts directory exists
        if (!is_dir($this->fontsDir)) {
            mkdir($this->fontsDir, 0755, true);
        }

        // Get list of all Google Fonts from API
        $io->section('Fetching Google Fonts list...');

        try {
            $response = $this->httpClient->request('GET',
                'https://www.googleapis.com/webfonts/v1/webfonts?key=AIzaSyDummyKeyForDemo');
            $fontsData = $response->toArray();
        } catch (Exception $e) {
            // Fallback: Use the complete Google Fonts list from our data class
            $io->warning('Could not fetch from Google Fonts API, using complete predefined list');
            $fontsData = $this->getCompleteGoogleFontsList();
        }

        $totalFonts = count($fontsData['items'] ?? $fontsData);
        $io->progressStart($totalFonts);

        $downloaded = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($fontsData['items'] ?? $fontsData as $font) {
            $fontFamily = $font['family'];
            $fontFile = $this->sanitizeFontName($fontFamily) . '-Regular.ttf';
            $fontPath = $this->fontsDir . $fontFile;

            // Skip if already exists
            if (file_exists($fontPath)) {
                $skipped++;
                $io->progressAdvance();
                continue;
            }

            try {
                // Download regular variant
                $downloadUrl = $this->getFontDownloadUrl($fontFamily);
                if ($downloadUrl) {
                    $fontContent = $this->httpClient->request('GET', $downloadUrl)->getContent();
                    file_put_contents($fontPath, $fontContent);
                    $downloaded++;
                } else {
                    $errors++;
                }
            } catch (Exception $e) {
                $io->error("Failed to download {$fontFamily}: " . $e->getMessage());
                $errors++;
            }

            $io->progressAdvance();
        }

        $io->progressFinish();

        $io->success([
            "Font download completed!",
            "Downloaded: {$downloaded} fonts",
            "Skipped (already exists): {$skipped} fonts",
            "Errors: {$errors} fonts"
        ]);

        return Command::SUCCESS;
    }

    private function sanitizeFontName(string $fontName): string
    {
        return str_replace([' ', '+', '-'], '', $fontName);
    }

    private function getFontDownloadUrl(string $fontFamily): ?string
    {
        // This is a simplified approach - in reality you'd need to parse Google Fonts CSS
        // and extract the actual font file URLs
        $sanitized = str_replace(' ', '+', $fontFamily);

        try {
            // Get CSS from Google Fonts
            $cssResponse = $this->httpClient->request('GET',
                "https://fonts.googleapis.com/css2?family={$sanitized}:wght@400&display=swap",
                ['headers' => ['User-Agent' => 'Mozilla/5.0 (compatible; FontDownloader/1.0)']]
            );

            $css = $cssResponse->getContent();

            // Extract font URL from CSS (simplified regex)
            if (preg_match('/url\((https:\/\/fonts\.gstatic\.com\/[^)]+\.ttf)\)/', $css, $matches)) {
                return $matches[1];
            }
        } catch (Exception $e) {
            // Ignore errors for individual fonts
        }

        return null;
    }

    private function getCompleteGoogleFontsList(): array
    {
        // Verwende die vollständige Liste aus GoogleFontsList
        $allFonts = GoogleFontsList::getExtendedGoogleFontsList();

        $items = [];
        foreach ($allFonts as $fontName) {
            $items[] = ['family' => $fontName];
        }

        return ['items' => $items];
    }

    private function getPopularGoogleFontsList(): array
    {
        return [
            'items' => [
                ['family' => 'Open Sans'],
            ]
        ];
    }
}
