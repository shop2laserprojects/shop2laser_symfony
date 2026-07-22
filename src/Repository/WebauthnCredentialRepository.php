<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\WebauthnCredential;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Webauthn\Bundle\Repository\PublicKeyCredentialSourceRepositoryInterface;
use Webauthn\PublicKeyCredentialSource;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * @extends ServiceEntityRepository<WebauthnCredential>
 */
class WebauthnCredentialRepository extends ServiceEntityRepository implements PublicKeyCredentialSourceRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WebauthnCredential::class);
    }

    public function findByUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => 'DESC']);
    }

    public function findByUserAndId(User $user, string $id): ?WebauthnCredential
    {
        return $this->findOneBy(['user' => $user, 'id' => $id]);
    }

    public function remove(WebauthnCredential $credential): void
    {
        $this->getEntityManager()->remove($credential);
        $this->getEntityManager()->flush();
    }

    /**
     * Implementierung des PublicKeyCredentialSourceRepositoryInterface
     */
    public function findOneByCredentialId(string $publicKeyCredentialId): ?PublicKeyCredentialSource
    {
        $credential = $this->findOneBy(['publicKeyCredentialId' => $publicKeyCredentialId]);

        if ($credential === null) {
            return null;
        }

        return $this->convertToPublicKeyCredentialSource($credential);
    }

    /**
     * Konvertiert ein WebauthnCredential-Objekt in ein PublicKeyCredentialSource-Objekt
     */
    private function convertToPublicKeyCredentialSource(WebauthnCredential $credential): PublicKeyCredentialSource
    {
        return new PublicKeyCredentialSource(
            $credential->getPublicKeyCredentialId(),
            $credential->getType(),
            $credential->getTransports(),
            $credential->getAttestationType(),
            $credential->getCredentialPublicKey(),
            $credential->getUserHandle(),
            $credential->getCounter()
        );
    }

    public function findAllForUserEntity(PublicKeyCredentialUserEntity $publicKeyCredentialUserEntity): array
    {
        $userHandle = $publicKeyCredentialUserEntity->getId();
        $credentials = $this->findBy(['userHandle' => $userHandle]);

        $sources = [];
        foreach ($credentials as $credential) {
            $sources[] = $this->convertToPublicKeyCredentialSource($credential);
        }

        return $sources;
    }

    public function saveCredentialSource(PublicKeyCredentialSource $publicKeyCredentialSource): void
    {
        $credential = $this->findOneBy(['publicKeyCredentialId' => $publicKeyCredentialSource->getPublicKeyCredentialId()]);

        if ($credential === null) {
            // Neues Credential erstellen
            $credential = new WebauthnCredential();
            $credential->setId(bin2hex(random_bytes(16))); // Generiere eine eindeutige ID
            $credential->setPublicKeyCredentialId($publicKeyCredentialSource->getPublicKeyCredentialId());
            $credential->setUserHandle($publicKeyCredentialSource->getUserHandle());

            // Finde den Benutzer anhand des UserHandle
            $userRepository = $this->getEntityManager()->getRepository(User::class);
            $user = $userRepository->find($publicKeyCredentialSource->getUserHandle());

            if ($user !== null) {
                $credential->setUser($user);
                $credential->setName('Security Key'); // Standard-Name
            }
        }

        // Aktualisiere die Credential-Daten
        $credential->setType($publicKeyCredentialSource->getType());
        $credential->setTransports($publicKeyCredentialSource->getTransports());
        $credential->setAttestationType($publicKeyCredentialSource->getAttestationType());
        $credential->setCredentialPublicKey($publicKeyCredentialSource->getCredentialPublicKey());
        $credential->setCounter($publicKeyCredentialSource->getCounter());

        // Speichern
        $this->getEntityManager()->persist($credential);
        $this->getEntityManager()->flush();
    }
}
