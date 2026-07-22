<?php

namespace App\Message;

class ProcessJsonOrderImportMessage
{
    private array $orderData;
    private string $userId;
    private string $source;
    private array $options;
    private ?string $jobId;

    public function __construct(
        array $orderData,
        string $userId,
        string $source = 'api',
        array $options = [],
        ?string $jobId = null
    ) {
        $this->orderData = $orderData;
        $this->userId = $userId;
        $this->source = $source;
        $this->options = $options;
        $this->jobId = $jobId;
    }

    public function getOrderData(): array
    {
        return $this->orderData;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function getJobId(): ?string
    {
        return $this->jobId;
    }
}
