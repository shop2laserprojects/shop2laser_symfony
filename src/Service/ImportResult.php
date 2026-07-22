<?php

namespace App\Service;

use DateTime;

class ImportResult
{
    private int $importedCount = 0;
    private int $existingCount = 0;
    private int $errorCount = 0;
    private ?string $error = null;
    private array $errors = [];
    private ?string $channel = null;
    private ?string $message = null;
    private ?DateTime $startTime = null;
    private ?DateTime $endTime = null;

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getImported(): int
    {
        return $this->importedCount;
    }

    public function incrementImported(): void
    {
        $this->importedCount++;
    }

    public function getExistingCount(): int
    {
        return $this->existingCount;
    }

    public function getExisting(): int
    {
        return $this->existingCount;
    }

    public function incrementExisting(): void
    {
        $this->existingCount++;
    }

    public function getErrorCount(): int
    {
        return $this->errorCount;
    }

    public function incrementErrors(): void
    {
        $this->errorCount++;
    }

    public function getTotalProcessed(): int
    {
        return $this->importedCount + $this->existingCount + $this->errorCount;
    }

    public function hasError(): bool
    {
        return $this->error !== null || !empty($this->errors);
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function setError(string $error): void
    {
        $this->error = $error;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function addError(string $error): void
    {
        $this->errors[] = $error;
        $this->errorCount++;
    }

    public function getChannel(): ?string
    {
        return $this->channel;
    }

    public function setChannel(string $channel): void
    {
        $this->channel = $channel;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(string $message): void
    {
        $this->message = $message;
    }

    public function getStartTime(): ?DateTime
    {
        return $this->startTime;
    }

    public function setStartTime(DateTime $startTime): void
    {
        $this->startTime = $startTime;
    }

    public function getEndTime(): ?DateTime
    {
        return $this->endTime;
    }

    public function setEndTime(DateTime $endTime): void
    {
        $this->endTime = $endTime;
    }

    public function isSuccessful(): bool
    {
        return !$this->hasError() && ($this->importedCount > 0 || $this->existingCount > 0);
    }

    public function toArray(): array
    {
        return [
            'imported' => $this->importedCount,
            'existing' => $this->existingCount,
            'errors' => $this->errorCount,
            'total_processed' => $this->getTotalProcessed(),
            'has_error' => $this->hasError(),
            'error' => $this->error,
            'error_list' => $this->errors,
            'channel' => $this->channel,
            'message' => $this->message,
            'start_time' => $this->startTime?->format('Y-m-d H:i:s'),
            'end_time' => $this->endTime?->format('Y-m-d H:i:s'),
            'successful' => $this->isSuccessful()
        ];
    }
}
