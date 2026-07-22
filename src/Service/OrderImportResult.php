<?php

namespace App\Service;

use App\Entity\OrderImportJob;

class OrderImportResult
{
    private ?OrderImportJob $job;
    private int $importedCount = 0;
    private int $updatedCount = 0;
    private int $skippedCount = 0;
    private int $positionCount = 0;
    private int $errorCount = 0;
    private array $errors = [];
    private array $generalErrors = [];

    public function __construct(?OrderImportJob $job = null, array $generalErrors = [])
    {
        $this->job = $job;
        $this->generalErrors = $generalErrors;
        $this->errorCount = count($generalErrors);
    }

    public function getJob(): ?OrderImportJob
    {
        return $this->job;
    }

    public function setJob(?OrderImportJob $job): void
    {
        $this->job = $job;
    }

    public function incrementImported(): void
    {
        $this->importedCount++;
    }

    public function incrementUpdated(): void
    {
        $this->updatedCount++;
    }

    public function incrementSkipped(): void
    {
        $this->skippedCount++;
    }

    public function incrementPositions(): void
    {
        $this->positionCount++;
    }

    public function addError(string $orderNumber, string $error): void
    {
        $this->errors[$orderNumber][] = $error;
        $this->errorCount++;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getUpdatedCount(): int
    {
        return $this->updatedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function getPositionCount(): int
    {
        return $this->positionCount;
    }

    public function getErrorCount(): int
    {
        return $this->errorCount;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getGeneralErrors(): array
    {
        return $this->generalErrors;
    }

    public function hasErrors(): bool
    {
        return $this->errorCount > 0;
    }

    public function getTotalProcessed(): int
    {
        return $this->importedCount + $this->updatedCount + $this->skippedCount;
    }

    public function getStats(): array
    {
        // Format errors for frontend display
        $errorDetails = [];

        // Add general errors (from validation failures)
        foreach ($this->generalErrors as $error) {
            $errorDetails[] = [
                'row' => null,
                'message' => $error,
                'order_number' => null,
                'sku' => null
            ];
        }

        // Add specific order errors (from processing failures)
        foreach ($this->errors as $orderNumber => $errorMessages) {
            foreach ($errorMessages as $message) {
                $errorDetails[] = [
                    'row' => null,
                    'message' => $message,
                    'order_number' => ($orderNumber !== 'general' && $orderNumber !== 'unknown') ? $orderNumber : null,
                    'sku' => null
                ];
            }
        }

        return [
            'orders_processed' => $this->getTotalProcessed(),
            'orders_imported' => $this->importedCount,
            'orders_updated' => $this->updatedCount,
            'orders_skipped' => $this->skippedCount,
            'positions_created' => $this->positionCount,
            'errors' => $this->errorCount,
            'error_details' => $errorDetails
        ];
    }

    public function isSuccessful(): bool
    {
        return $this->errorCount === 0 && $this->getTotalProcessed() > 0;
    }
}
