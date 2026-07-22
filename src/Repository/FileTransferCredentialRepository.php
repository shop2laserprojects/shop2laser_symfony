<?php

namespace App\Repository;

use App\Entity\FileTransferCredential;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FileTransferCredential>
 *
 * @method FileTransferCredential|null find($id, $lockMode = null, $lockVersion = null)
 * @method FileTransferCredential|null findOneBy(array $criteria, array $orderBy = null)
 * @method FileTransferCredential[]    findAll()
 * @method FileTransferCredential[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class FileTransferCredentialRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FileTransferCredential::class);
    }
}
