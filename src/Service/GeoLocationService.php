<?php

namespace App\Service;

use Exception;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class GeoLocationService
{
    public function __construct(
        private HttpClientInterface $httpClient
    ) {
    }

    public function getCountryFromIp(string $ipAddress): ?string
    {
        // Skip for local/private IPs
        if ($this->isPrivateIp($ipAddress)) {
            return 'DE'; // Default to Germany for local development
        }

        try {
            // Using a free IP geolocation service
            $response = $this->httpClient->request('GET', "http://ip-api.com/json/{$ipAddress}?fields=countryCode");
            $data = $response->toArray();

            if ($data['countryCode'] ?? null) {
                return $data['countryCode'];
            }
        } catch (Exception $e) {
            // Log error but don't fail
            error_log("GeoLocation API error: " . $e->getMessage());
        }

        return null;
    }

    public function getLocationInfo(string $ipAddress): array
    {
        // Skip for local/private IPs
        if ($this->isPrivateIp($ipAddress)) {
            return [
                'country' => 'DE',
                'country_name' => 'Germany',
                'city' => 'Local',
                'region' => 'Local'
            ];
        }

        try {
            $response = $this->httpClient->request('GET',
                "http://ip-api.com/json/{$ipAddress}?fields=country,countryCode,regionName,city");
            $data = $response->toArray();

            return [
                'country' => $data['countryCode'] ?? null,
                'country_name' => $data['country'] ?? null,
                'city' => $data['city'] ?? null,
                'region' => $data['regionName'] ?? null
            ];
        } catch (Exception $e) {
            error_log("GeoLocation API error: " . $e->getMessage());
            return [
                'country' => null,
                'country_name' => null,
                'city' => null,
                'region' => null
            ];
        }
    }

    public function isLocationSuspicious(
        string $currentCountry,
        ?string $lastCountry,
        array $trustedCountries = []
    ): bool {
        // If no last country, not suspicious
        if (!$lastCountry) {
            return false;
        }

        // If same country as last login, not suspicious
        if ($currentCountry === $lastCountry) {
            return false;
        }

        // If current country is in trusted countries, not suspicious
        if (in_array($currentCountry, $trustedCountries, true)) {
            return false;
        }

        // Different country and not trusted = suspicious
        return true;
    }

    private function isPrivateIp(string $ip): bool
    {
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
}
