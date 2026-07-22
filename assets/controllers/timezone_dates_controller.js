import { Controller } from '@hotwired/stimulus'

// data-controller="timezone-dates"
// data-timezone="Europe/Berlin" (preferred)
// data-country="DE" (fallback)
// data-timestamp="1752582002"
// data-locale="en" (user's chosen locale)
export default class extends Controller {
    static values = {
        timezone: String,
        country: String,
        timestamp: Number,
        locale: String
    }

    connect() {
        const timezone = this.getEffectiveTimezone()
        const date = new Date(this.timestampValue * 1000)

        // Use user's chosen locale, fallback to browser language
        const locale = this.localeValue || navigator.language

        const formatted = new Intl.DateTimeFormat(locale, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: timezone
        }).format(date)

        this.element.textContent = formatted
    }

    getEffectiveTimezone() {
        // Use explicit timezone if available, otherwise fall back to country-based timezone
        if (this.timezoneValue) {
            return this.timezoneValue
        }
        
        if (this.countryValue) {
            return this.getTimezoneForCountry(this.countryValue)
        }
        
        return 'UTC'
    }

    getTimezoneForCountry(countryCode) {
        const map = {
            // Africa
            'DZ': 'Africa/Algiers',
            'AO': 'Africa/Luanda',
            'EG': 'Africa/Cairo',
            'ET': 'Africa/Addis_Ababa',
            'CI': 'Africa/Abidjan',
            'GH': 'Africa/Accra',
            'KE': 'Africa/Nairobi',
            'MA': 'Africa/Casablanca',
            'NG': 'Africa/Lagos',
            'ZA': 'Africa/Johannesburg',
            'TZ': 'Africa/Dar_es_Salaam',
            'TN': 'Africa/Tunis',
            'UG': 'Africa/Kampala',

            // Asia
            'AE': 'Asia/Dubai',
            'CN': 'Asia/Shanghai',
            'IN': 'Asia/Kolkata',
            'ID': 'Asia/Jakarta',
            'IQ': 'Asia/Baghdad',
            'IR': 'Asia/Tehran',
            'IL': 'Asia/Jerusalem',
            'JP': 'Asia/Tokyo',
            'JO': 'Asia/Amman',
            'KZ': 'Asia/Almaty',
            'KR': 'Asia/Seoul',
            'MY': 'Asia/Kuala_Lumpur',
            'PH': 'Asia/Manila',
            'QA': 'Asia/Qatar',
            'RU': 'Europe/Moscow',
            'SA': 'Asia/Riyadh',
            'SG': 'Asia/Singapore',
            'TH': 'Asia/Bangkok',
            'TR': 'Europe/Istanbul',
            'VN': 'Asia/Ho_Chi_Minh',

            // Europe
            'AL': 'Europe/Tirane',
            'AT': 'Europe/Vienna',
            'BE': 'Europe/Brussels',
            'BG': 'Europe/Sofia',
            'CH': 'Europe/Zurich',
            'CZ': 'Europe/Prague',
            'DE': 'Europe/Berlin',
            'DK': 'Europe/Copenhagen',
            'EE': 'Europe/Tallinn',
            'ES': 'Europe/Madrid',
            'FI': 'Europe/Helsinki',
            'FR': 'Europe/Paris',
            'GB': 'Europe/London',
            'GR': 'Europe/Athens',
            'HR': 'Europe/Zagreb',
            'HU': 'Europe/Budapest',
            'IE': 'Europe/Dublin',
            'IT': 'Europe/Rome',
            'LT': 'Europe/Vilnius',
            'LU': 'Europe/Luxembourg',
            'LV': 'Europe/Riga',
            'NL': 'Europe/Amsterdam',
            'NO': 'Europe/Oslo',
            'PL': 'Europe/Warsaw',
            'PT': 'Europe/Lisbon',
            'RO': 'Europe/Bucharest',
            'SE': 'Europe/Stockholm',
            'SI': 'Europe/Ljubljana',
            'SK': 'Europe/Bratislava',

            // North America
            'BS': 'America/Nassau',
            'CA': 'America/Toronto',
            'CR': 'America/Costa_Rica',
            'CU': 'America/Havana',
            'DO': 'America/Santo_Domingo',
            'GT': 'America/Guatemala',
            'HN': 'America/Tegucigalpa',
            'JM': 'America/Jamaica',
            'MX': 'America/Mexico_City',
            'PA': 'America/Panama',
            'US': 'America/New_York',

            // South America
            'AR': 'America/Argentina/Buenos_Aires',
            'BO': 'America/La_Paz',
            'BR': 'America/Sao_Paulo',
            'CL': 'America/Santiago',
            'CO': 'America/Bogota',
            'EC': 'America/Guayaquil',
            'PE': 'America/Lima',
            'PY': 'America/Asuncion',
            'UY': 'America/Montevideo',
            'VE': 'America/Caracas',

            // Oceania
            'AU': 'Australia/Sydney',
            'FJ': 'Pacific/Fiji',
            'NZ': 'Pacific/Auckland',
            'PG': 'Pacific/Port_Moresby',
            'WS': 'Pacific/Apia'
        }

        return map[countryCode] || 'UTC'
    }
}
