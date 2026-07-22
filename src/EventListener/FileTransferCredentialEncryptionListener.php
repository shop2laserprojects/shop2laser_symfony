<?php

namespace App\EventListener;

use App\Entity\FileTransferCredential;
use App\Service\EncryptionService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;

#[AsDoctrineListener('prePersist')]
#[AsDoctrineListener('preUpdate')]
#[AsDoctrineListener('postLoad')]
class FileTransferCredentialEncryptionListener
{
    public function __construct(
        private EncryptionService $encryptionService
    ) {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof FileTransferCredential) {
            return;
        }

        $this->encryptPassword($entity);
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof FileTransferCredential) {
            return;
        }

        $this->encryptPassword($entity);
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof FileTransferCredential) {
            return;
        }

        $this->decryptPassword($entity);
    }

    private function encryptPassword(FileTransferCredential $entity): void
    {
        if ($entity->getPassword() !== null && $entity->getPassword() !== '') {
            $encrypted = $this->encryptionService->encrypt($entity->getPassword());
            $entity->setEncryptedPassword($encrypted);
        }
    }

    private function decryptPassword(FileTransferCredential $entity): void
    {
        if ($entity->getEncryptedPassword() !== null) {
            $decrypted = $this->encryptionService->decrypt($entity->getEncryptedPassword());
            $entity->setPassword($decrypted);
        }
    }
}
