<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Webauthn\Bundle\Repository\PublicKeyCredentialUserEntityRepositoryInterface;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * @extends ServiceEntityRepository<User>
 *
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface, PublicKeyCredentialUserEntityRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Find users that have API credentials configured
     */
    public function findUsersWithApiCredentials(): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.apiCredentials', 'ac')
            ->groupBy('u.uuid')
            ->getQuery()
            ->getResult();
    }

    /**
     * Implementierung des PublicKeyCredentialUserEntityRepositoryInterface
     */
    public function findOneByUsername(string $username): ?PublicKeyCredentialUserEntity
    {
        $user = $this->findOneByEmail($username);

        if ($user === null) {
            return null;
        }

        return new PublicKeyCredentialUserEntity(
            $user->getEmailAddress(),
            $user->getUuid(),
            $user->getCompanyName(),
            null // Icon ist optional
        );
    }

    public function findOneByEmail(string $email): ?User
    {
        $qb = $this->createQueryBuilder('u')
            ->andWhere('u.emailAddress = :email')
            ->setParameter('email', $email)
            ->setMaxResults(1);

        $result = $qb->getQuery()->getResult();
        return $result ? $result[0] : null;
    }

    public function findOneByUserHandle(string $userHandle): ?PublicKeyCredentialUserEntity
    {
        $user = $this->find($userHandle);

        if ($user === null) {
            return null;
        }

        return new PublicKeyCredentialUserEntity(
            $user->getEmailAddress(),
            $user->getUuid(),
            $user->getCompanyName(),
            null // Icon ist optional
        );
    }
}
