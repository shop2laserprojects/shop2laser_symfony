<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig Extension für kundenspezifische Environment-Funktionen
 * Stellt Funktionen für Logo, Name und CSS basierend auf CUSTOMER_ENV zur Verfügung
 */
class EnvironmentExtension extends AbstractExtension
{
    /**
     * Registriert die verfügbaren Twig-Funktionen
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('customer_logo', [$this, 'getCustomerLogo']),
            new TwigFunction('customer_name', [$this, 'getCustomerName']),
            new TwigFunction('customer_css', [$this, 'getCustomerCss']),
            new TwigFunction('is_customer_env', [$this, 'isCustomerEnv']),
        ];
    }

    /**
     * Gibt den Pfad zum kundenspezifischen Logo zurück
     *
     * @return string Der Pfad zum Logo (relativ zum public Verzeichnis)
     */
    public function getCustomerLogo(): string
    {
        $customerEnv = $_ENV['CUSTOMER_ENV'] ?? 'default';

        return match ($customerEnv) {
            'epilog' => 'img/epilog.png',
            // Weitere Kunden können hier einfach hinzugefügt werden
            // 'kunde2' => 'img/kunde2.png',
            default => 'img/shop2laser.svg',
        };
    }

    /**
     * Gibt den kundenspezifischen Namen zurück
     *
     * @return string Der Name des Kunden oder SHOP2LASER als Standard
     */
    public function getCustomerName(): string
    {
        $customerEnv = $_ENV['CUSTOMER_ENV'] ?? 'default';

        return match ($customerEnv) {
            'epilog' => 'EPILOG',
            // Weitere Kunden können hier einfach hinzugefügt werden
            // 'kunde2' => 'KUNDE2',
            default => 'SHOP2LASER',
        };
    }

    /**
     * Gibt den Pfad zur kundenspezifischen CSS-Datei zurück
     *
     * @return string|null Der CSS-Pfad oder null wenn keine spezielle CSS existiert
     */
    public function getCustomerCss(): ?string
    {
        $customerEnv = $_ENV['CUSTOMER_ENV'] ?? 'default';

        return match ($customerEnv) {
            'epilog' => 'styles/epilog.css',
            // Weitere Kunden können hier einfach hinzugefügt werden
            // 'kunde2' => 'styles/kunde2.css',
            default => null,
        };
    }

    /**
     * Prüft, ob die aktuelle Environment einem bestimmten Kunden entspricht
     *
     * @param string $env Die zu prüfende Environment
     * @return bool True wenn die Environment übereinstimmt
     */
    public function isCustomerEnv(string $env): bool
    {
        return ($_ENV['CUSTOMER_ENV'] ?? 'default') === $env;
    }
}
