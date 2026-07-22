<?php

namespace App\Service;

use App\Repository\UserRepository;
use DateTime;

class CustomerNumberService
{
    private const ALLOWED_CHARS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const PREFIX = 'SL';
    private const CODE_LENGTH = 5;

    public function __construct(
        private UserRepository $userRepository
    ) {
    }

    /**
     * Generiert eine neue, eindeutige Kundennummer
     */
    public function generateCustomerNumber(?string $year = null): string
    {
        $year = $year ?: (new DateTime())->format('Y');
        $maxAttempts = 100;
        
        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $code = $this->generateRandomCode();
            $checkDigit = $this->calculateCheckDigit($year . $code);
            $customerNumber = self::PREFIX . '-' . $year . '-' . $code . '-' . $checkDigit;
            
            // Prüfe ob die Nummer bereits existiert
            if (!$this->customerNumberExists($customerNumber)) {
                return $customerNumber;
            }
        }
        
        throw new \RuntimeException('Konnte keine eindeutige Kundennummer generieren nach ' . $maxAttempts . ' Versuchen');
    }

    /**
     * Generiert einen zufälligen 5-stelligen Code ohne verwechselbare Zeichen
     */
    private function generateRandomCode(): string
    {
        $code = '';
        $charCount = strlen(self::ALLOWED_CHARS);
        
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALLOWED_CHARS[random_int(0, $charCount - 1)];
        }
        
        return $code;
    }

    /**
     * Berechnet eine Prüfziffer basierend auf dem Luhn-Algorithmus (modifiziert für Alphanumerisch)
     */
    private function calculateCheckDigit(string $input): string
    {
        $sum = 0;
        $chars = self::ALLOWED_CHARS;
        $charMap = array_flip(str_split($chars));
        
        // Konvertiere Zeichen zu Zahlen
        $numbers = [];
        for ($i = 0; $i < strlen($input); $i++) {
            $char = $input[$i];
            if (isset($charMap[$char])) {
                $numbers[] = $charMap[$char];
            } else {
                // Für Zahlen im Jahr
                $numbers[] = (int)$char;
            }
        }
        
        // Modifizierter Luhn-Algorithmus
        $length = count($numbers);
        for ($i = 0; $i < $length; $i++) {
            $value = $numbers[$i];
            if (($length - $i) % 2 === 0) {
                $value *= 2;
                if ($value >= strlen($chars)) {
                    $value = ($value % strlen($chars)) + 1;
                }
            }
            $sum += $value;
        }
        
        $checkDigit = (strlen($chars) - ($sum % strlen($chars))) % strlen($chars);
        return $chars[$checkDigit];
    }

    /**
     * Prüft ob eine Kundennummer bereits existiert
     */
    private function customerNumberExists(string $customerNumber): bool
    {
        return $this->userRepository->findOneBy(['customerNumber' => $customerNumber]) !== null;
    }

    /**
     * Validiert das Format einer Kundennummer
     */
    public function validateCustomerNumberFormat(string $customerNumber): bool
    {
        // Format: SL-YYYY-XXXXX-C
        $pattern = '/^' . self::PREFIX . '-\d{4}-[' . self::ALLOWED_CHARS . ']{' . self::CODE_LENGTH . '}-[' . self::ALLOWED_CHARS . ']$/';
        return preg_match($pattern, $customerNumber) === 1;
    }

    /**
     * Validiert eine Kundennummer inklusive Prüfziffer
     */
    public function validateCustomerNumber(string $customerNumber): bool
    {
        if (!$this->validateCustomerNumberFormat($customerNumber)) {
            return false;
        }
        
        $parts = explode('-', $customerNumber);
        if (count($parts) !== 4) {
            return false;
        }
        
        $year = $parts[1];
        $code = $parts[2];
        $providedCheckDigit = $parts[3];
        
        $calculatedCheckDigit = $this->calculateCheckDigit($year . $code);
        
        return $providedCheckDigit === $calculatedCheckDigit;
    }
}
