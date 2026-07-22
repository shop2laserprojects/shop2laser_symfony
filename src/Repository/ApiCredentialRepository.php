<?php

namespace App\Repository;

use App\Entity\ApiCredential;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiCredential>
 *
 * @method ApiCredential|null find($id, $lockMode = null, $lockVersion = null)
 * @method ApiCredential|null findOneBy(array $criteria, array $orderBy = null)
 * @method ApiCredential[]    findAll()
 * @method ApiCredential[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ApiCredentialRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiCredential::class);
    }

    public function findByUserAndService(User $user, string $service): ?ApiCredential
    {
        return $this->findOneBy([
            'user' => $user,
            'service' => $service
        ]);
    }

    /**
     * Find all users who have credentials for a specific service
     */
    public function findUsersWithServiceCredentials(string $service): array
    {
        // First get all credentials for the service
        $credentials = $this->findBy(['service' => $service]);

        // Extract unique users from credentials
        $users = [];
        $userIds = [];

        foreach ($credentials as $credential) {
            $user = $credential->getUser();
            $userId = $user->getUuid();

            // Only add each user once
            if (!in_array($userId, $userIds)) {
                $users[] = $user;
                $userIds[] = $userId;
            }
        }

        return $users;
    }

    /**
     * Find all credentials grouped by service
     */
    public function findAllGroupedByService(): array
    {
        $credentials = $this->findAll();
        $result = [];

        foreach ($credentials as $credential) {
            $service = $credential->getService();
            if (!isset($result[$service])) {
                $result[$service] = [];
            }
            $result[$service][] = $credential;
        }

        return $result;
    }
}
