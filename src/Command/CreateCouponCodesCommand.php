<?php

namespace App\Command;

use App\Config\SubscriptionPlans;
use App\Entity\Coupon;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:create-coupon-codes',
    description: 'Creates coupon codes for registration',
)]
class CreateCouponCodesCommand extends Command
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
    }

    protected function configure(): void
    {
        $this
            ->addOption('code', null, InputOption::VALUE_OPTIONAL, 'Specific coupon code to create')
            ->addOption('plan', null, InputOption::VALUE_OPTIONAL, 'Subscription plan for the coupon',
                SubscriptionPlans::Selbststandiger->value)
            ->addOption('limit', null, InputOption::VALUE_OPTIONAL, 'Usage limit for the coupon', 10)
            ->addOption('valid-until', null, InputOption::VALUE_OPTIONAL, 'Valid until date (YYYY-MM-DD)', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $specificCode = $input->getOption('code');
        $plan = $input->getOption('plan');
        $limit = (int)$input->getOption('limit');
        $validUntilStr = $input->getOption('valid-until');

        $validUntil = null;
        if ($validUntilStr) {
            $validUntil = new DateTime($validUntilStr);
        }

        if ($specificCode) {
            // Create a specific coupon code
            $this->createCoupon($specificCode, $plan, $limit, $validUntil, $io);
        } else {
            // Create default coupon codes
            $this->createDefaultCoupons($io);
        }

        $io->success('Coupon codes created successfully.');

        return Command::SUCCESS;
    }

    private function createCoupon(
        string $code,
        string $plan,
        ?int $limit,
        ?DateTime $validUntil,
        SymfonyStyle $io
    ): void {
        $coupon = new Coupon();
        $coupon->setCode($code);
        $coupon->setSubscriptionPlan($plan);
        $coupon->setUsageLimit($limit);
        $coupon->setValidUntil($validUntil);
        $coupon->setIsActive(true);
        $coupon->setUsageCount(0);

        $now = new DateTime();
        $coupon->setCtime($now);
        $coupon->setMtime($now);

        $description = "Coupon for $plan plan";
        if ($limit) {
            $description .= " (limited to $limit uses)";
        }
        if ($validUntil) {
            $description .= " (valid until " . $validUntil->format('Y-m-d') . ")";
        }
        $coupon->setDescription($description);

        try {
            $this->entityManager->persist($coupon);
            $this->entityManager->flush();
            $io->text("Created coupon: $code for plan $plan");
        } catch (Exception $e) {
            $io->error("Failed to create coupon $code: " . $e->getMessage());
        }
    }

    private function createDefaultCoupons(SymfonyStyle $io): void
    {
        // Create a Selbststandiger plan coupon
        $this->createCoupon(
            'SELBST2025',
            SubscriptionPlans::Selbststandiger->value,
            10,
            new DateTime('2025-12-31'),
            $io
        );

        // Create an Unternehmen plan coupon
        $this->createCoupon(
            'UNTERNEHMEN2025',
            SubscriptionPlans::Unternehmen->value,
            5,
            new DateTime('2025-12-31'),
            $io
        );

        // Create an unlimited trial extension coupon
        $this->createCoupon(
            'EXTENDTRIAL',
            SubscriptionPlans::Trial->value,
            null,
            null,
            $io
        );
    }
}
