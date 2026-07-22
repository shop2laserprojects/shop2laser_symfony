<?php

namespace App\Repository;

use App\Entity\Product;
use App\Entity\ProductType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }


    /**
     * Find a product by SKU for a specific user
     */
    public function findBySku(string $sku, $user = null): ?Product
    {
        $qb = $this->createQueryBuilder('p')
            ->where('p.sku = :sku')
            ->setParameter('sku', $sku);

        // Add user filter if provided
        if ($user !== null) {
            $qb->andWhere('p.user_id = :user')
                ->setParameter('user', $user);
        }

        return $qb->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find a product by any identifier (SKU or via ProductChannel)
     */
    public function findByAnyIdentifier(string $identifier, $user = null): ?Product
    {
        // First try to find by SKU
        $product = $this->findBySku($identifier, $user);
        if ($product) {
            return $product;
        }

        // Then try to find via ProductChannel (any channel)
        $qb = $this->createQueryBuilder('p')
            ->join('p.productChannels', 'pc')
            ->where('pc.external_id = :identifier OR pc.external_article_number = :identifier')
            ->setParameter('identifier', $identifier);

        // Add user filter if provided
        if ($user !== null) {
            $qb->andWhere('p.user_id = :user')
                ->setParameter('user', $user);
        }

        return $qb->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find a product by channel and external identifier
     */
    public function findByChannelAndExternalId(string $channel, string $externalId, $user = null): ?Product
    {
        $qb = $this->createQueryBuilder('p')
            ->join('p.productChannels', 'pc')
            ->where('pc.channel = :channel')
            ->andWhere('pc.external_id = :externalId')
            ->setParameter('channel', $channel)
            ->setParameter('externalId', $externalId);

        // Add user filter if provided
        if ($user !== null) {
            $qb->andWhere('p.user_id = :user')
                ->setParameter('user', $user);
        }

        return $qb->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find a product by channel and external article number
     */
    public function findByChannelAndExternalArticleNumber(string $channel, string $externalArticleNumber, $user = null): ?Product
    {
        $qb = $this->createQueryBuilder('p')
            ->join('p.productChannels', 'pc')
            ->where('pc.channel = :channel')
            ->andWhere('pc.external_article_number = :externalArticleNumber')
            ->setParameter('channel', $channel)
            ->setParameter('externalArticleNumber', $externalArticleNumber);

        // Add user filter if provided
        if ($user !== null) {
            $qb->andWhere('p.user_id = :user')
                ->setParameter('user', $user);
        }

        return $qb->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find a product by channel and any identifier (external_id or external_article_number)
     */
    public function findByChannelAndAnyIdentifier(string $channel, string $identifier, $user = null): ?Product
    {
        $qb = $this->createQueryBuilder('p')
            ->join('p.productChannels', 'pc')
            ->where('pc.channel = :channel')
            ->andWhere('(pc.external_id = :identifier OR pc.external_article_number = :identifier)')
            ->setParameter('channel', $channel)
            ->setParameter('identifier', $identifier);

        // Add user filter if provided
        if ($user !== null) {
            $qb->andWhere('p.user_id = :user')
                ->setParameter('user', $user);
        }

        return $qb->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find a product by SKU first, then by channel and identifier as fallback
     */
    public function findBySkuOrChannelIdentifier(string $channel, string $identifier, $user = null): ?Product
    {
        // First try to find by SKU
        $product = $this->findBySku($identifier, $user);
        
        if ($product) {
            return $product;
        }

        // Fallback: find by channel and identifier
        return $this->findByChannelAndAnyIdentifier($channel, $identifier, $user);
    }
}
