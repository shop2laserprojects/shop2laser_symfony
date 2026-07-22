<?php

namespace App\Message;

/**
 * Message für asynchrone Verarbeitung von File Transfer Order Imports
 */
class ProcessFileTransferOrderImportMessage
{
    public function __construct(
        private string $credentialUuid,
        private string $zipFilePath
    ) {
    }

    public function getCredentialUuid(): string
    {
        return $this->credentialUuid;
    }

    public function getZipFilePath(): string
    {
        return $this->zipFilePath;
    }
}