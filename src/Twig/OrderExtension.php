<?php

namespace App\Twig;

use App\Config\OrderStatuses;
use App\Repository\OrderRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

class OrderExtension extends AbstractExtension implements GlobalsInterface
{
    public function __construct(
        private OrderRepository $orderRepository,
        private Security $security
    ) {
    }

    public function getGlobals(): array
    {
        $user = $this->security->getUser();
        if (!$user) {
            return ['orders_to_process_count' => 0];
        }

        $ordersToProcessCount = $this->orderRepository->countOrdersByStatusForUser(
            OrderStatuses::ToProcess->value,
            $user
        );

        return ['orders_to_process_count' => $ordersToProcessCount];
    }
}
