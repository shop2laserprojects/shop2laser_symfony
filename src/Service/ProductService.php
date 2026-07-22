<?php

namespace App\Service;

use App\Entity\Product;
use App\Repository\OrderPositionRepository;

class ProductService
{
    private OrderPositionRepository $orderPositionRepository;

    public function __construct(OrderPositionRepository $orderPositionRepository)
    {
        $this->orderPositionRepository = $orderPositionRepository;
    }

    public function isProductReferenced(Product $product): bool
    {
        $count = $this->orderPositionRepository->createQueryBuilder('op')
            ->where('op.product_id = :product')
            ->setParameter('product', $product)
            ->getQuery()
            ->getScalarResult();

        return count($count) > 0;
    }
}
