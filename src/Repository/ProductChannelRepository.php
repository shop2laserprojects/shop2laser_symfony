<?php

namespace App\Repository;

use App\Entity\ProductChannel;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProductChannel>
 */
class ProductChannelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProductChannel::class);
    }

    /**
     * Find a ProductChannel by channel and external_id for a specific user
     */
    public function findByChannelAndExternalId(string $channel, string $externalId, User $user): ?ProductChannel
    {
        return $this->createQueryBuilder('pc')
            ->join('pc.product', 'p')
            ->where('pc.channel = :channel')
            ->andWhere('pc.external_id = :externalId')
            ->andWhere('p.user_id = :user')
            ->setParameter('channel', $channel)
            ->setParameter('externalId', $externalId)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find a ProductChannel by channel and external_article_number for a specific user
     */
    public function findByChannelAndExternalArticleNumber(string $channel, string $externalArticleNumber, User $user): ?ProductChannel
    {
        return $this->createQueryBuilder('pc')
            ->join('pc.product', 'p')
            ->where('pc.channel = :channel')
            ->andWhere('pc.external_article_number = :externalArticleNumber')
            ->andWhere('p.user_id = :user')
            ->setParameter('channel', $channel)
            ->setParameter('externalArticleNumber', $externalArticleNumber)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find a ProductChannel by channel and any identifier (external_id or external_article_number) for a specific user
     */
    public function findByChannelAndAnyIdentifier(string $channel, string $identifier, User $user): ?ProductChannel
    {
        return $this->createQueryBuilder('pc')
            ->join('pc.product', 'p')
            ->where('pc.channel = :channel')
            ->andWhere('(pc.external_id = :identifier OR pc.external_article_number = :identifier)')
            ->andWhere('p.user_id = :user')
            ->setParameter('channel', $channel)
            ->setParameter('identifier', $identifier)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find all ProductChannels for a specific product
     */
    public function findByProduct($product): array
    {
        return $this->createQueryBuilder('pc')
            ->where('pc.product = :product')
            ->setParameter('product', $product)
            ->orderBy('pc.channel', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find or create a ProductChannel for a specific product and channel
     */
    public function findOrCreateForProductAndChannel($product, string $channel): ProductChannel
    {
        $productChannel = $this->createQueryBuilder('pc')
            ->where('pc.product = :product')
            ->andWhere('pc.channel = :channel')
            ->setParameter('product', $product)
            ->setParameter('channel', $channel)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$productChannel) {
            $productChannel = new ProductChannel();
            $productChannel->setProduct($product);
            $productChannel->setChannel($channel);
        }

        return $productChannel;
    }
}
