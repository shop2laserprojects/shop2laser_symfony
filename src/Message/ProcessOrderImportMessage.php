<?php

namespace App\Message;

class ProcessOrderImportMessage
{
    public function __construct(
        private string $jobUuid,
        private string $channel,
        private array $options = []
    ) {
    }

    public function getJobUuid(): string
    {
        return $this->jobUuid;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    public function getOptions(): array
    {
        return $this->options;
    }
}
