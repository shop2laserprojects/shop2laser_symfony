<?php

namespace App\Service;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;

class CountryService
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    /**
     * Get grouped countries with translations
     */
    public function getGroupedCountries(string $locale = 'de'): array
    {
        // Define country groups
        $groups = [
            'Europe' => [
                'AD',
                'AL',
                'AT',
                'BA',
                'BE',
                'BG',
                'BY',
                'CH',
                'CZ',
                'DE',
                'DK',
                'EE',
                'ES',
                'FI',
                'FR',
                'GB',
                'GR',
                'HR',
                'HU',
                'IE',
                'IS',
                'IT',
                'LI',
                'LT',
                'LU',
                'LV',
                'MC',
                'MD',
                'ME',
                'MK',
                'MT',
                'NL',
                'NO',
                'PL',
                'PT',
                'RO',
                'RS',
                'RU',
                'SE',
                'SI',
                'SK',
                'SM',
                'UA',
                'VA',
                'XK'
            ],
            'North America' => [
                'AG',
                'BS',
                'BB',
                'BZ',
                'CA',
                'CR',
                'CU',
                'DM',
                'DO',
                'GD',
                'GT',
                'HN',
                'HT',
                'JM',
                'KN',
                'LC',
                'MX',
                'NI',
                'PA',
                'SV',
                'TT',
                'US',
                'VC'
            ],
            'South America' => [
                'AR',
                'BO',
                'BR',
                'CL',
                'CO',
                'EC',
                'FK',
                'GF',
                'GY',
                'PE',
                'PY',
                'SR',
                'UY',
                'VE'
            ],
            'Asia' => [
                'AE',
                'AF',
                'AM',
                'AZ',
                'BD',
                'BH',
                'BN',
                'BT',
                'CN',
                'GE',
                'HK',
                'ID',
                'IL',
                'IN',
                'IQ',
                'IR',
                'JO',
                'JP',
                'KG',
                'KH',
                'KP',
                'KR',
                'KW',
                'KZ',
                'LA',
                'LB',
                'LK',
                'MM',
                'MN',
                'MO',
                'MV',
                'MY',
                'NP',
                'OM',
                'PH',
                'PK',
                'PS',
                'QA',
                'SA',
                'SG',
                'SY',
                'TH',
                'TJ',
                'TL',
                'TM',
                'TR',
                'TW',
                'UZ',
                'VN',
                'YE'
            ],
            'Africa' => [
                'AO',
                'BF',
                'BI',
                'BJ',
                'BW',
                'CD',
                'CF',
                'CG',
                'CI',
                'CM',
                'CV',
                'DJ',
                'DZ',
                'EG',
                'EH',
                'ER',
                'ET',
                'GA',
                'GH',
                'GM',
                'GN',
                'GQ',
                'GW',
                'KE',
                'KM',
                'LR',
                'LS',
                'LY',
                'MA',
                'MG',
                'ML',
                'MR',
                'MU',
                'MW',
                'MZ',
                'NA',
                'NE',
                'NG',
                'RW',
                'SC',
                'SD',
                'SL',
                'SN',
                'SO',
                'SS',
                'ST',
                'SZ',
                'TD',
                'TG',
                'TN',
                'TZ',
                'UG',
                'ZA',
                'ZM',
                'ZW'
            ],
            'Oceania' => [
                'AU',
                'FJ',
                'FM',
                'KI',
                'MH',
                'NR',
                'NZ',
                'PG',
                'PW',
                'SB',
                'TO',
                'TV',
                'VU',
                'WS'
            ]
        ];

        $groupedCountries = [];

        foreach ($groups as $groupName => $countryCodes) {
            $countries = [];

            foreach ($countryCodes as $countryCode) {
                // Check if country exists in Symfony's country list
                if (Countries::exists($countryCode)) {
                    $countries[$countryCode] = Countries::getName($countryCode, $locale);
                }
            }

            // Sort countries by name within each group
            asort($countries);

            if (!empty($countries)) {
                $groupedCountries[$groupName] = $countries;
            }
        }

        return $groupedCountries;
    }

    /**
     * Get group name translations using Symfony translator
     */
    public function getGroupTranslations(string $locale = 'de'): array
    {
        return [
            'Europe' => $this->translator->trans('security.register.country_groups.europe', [], 'security', $locale),
            'North America' => $this->translator->trans('security.register.country_groups.north_america', [],
                'security', $locale),
            'South America' => $this->translator->trans('security.register.country_groups.south_america', [],
                'security', $locale),
            'Asia' => $this->translator->trans('security.register.country_groups.asia', [], 'security', $locale),
            'Africa' => $this->translator->trans('security.register.country_groups.africa', [], 'security', $locale),
            'Oceania' => $this->translator->trans('security.register.country_groups.oceania', [], 'security', $locale)
        ];
    }

    /**
     * Get default country based on locale
     */
    public function getDefaultCountry(string $locale = 'de'): string
    {
        return match ($locale) {
            'en' => 'US', // United States for English
            'de' => 'DE', // Germany for German
            default => 'DE' // Default to Germany
        };
    }
}
