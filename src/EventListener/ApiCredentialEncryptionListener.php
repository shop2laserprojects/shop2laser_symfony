<?php

namespace App\EventListener;

use App\Entity\ApiCredential;
use App\Service\EncryptionService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;

#[AsDoctrineListener('prePersist')]
#[AsDoctrineListener('preUpdate')]
#[AsDoctrineListener('postLoad')]
class ApiCredentialEncryptionListener
{
    public function __construct(
        private EncryptionService $encryptionService
    ) {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof ApiCredential) {
            return;
        }

        $this->encryptPassword($entity);
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof ApiCredential) {
            return;
        }

        $this->encryptPassword($entity);
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $entity = $args->getObject();

        if (!$entity instanceof ApiCredential) {
            return;
        }

        $this->decryptPassword($entity);
    }

    private function encryptPassword(ApiCredential $entity): void
    {
        if ($entity->getPassword() !== null) {
            $encrypted = $this->encryptionService->encrypt($entity->getPassword());
            $entity->setEncryptedPassword($encrypted);
        }
    }

    private function decryptPassword(ApiCredential $entity): void
    {
        if ($entity->getEncryptedPassword() !== null) {
            $decrypted = $this->encryptionService->decrypt($entity->getEncryptedPassword());
            $entity->setPassword($decrypted);
        }
    }
}
