<?php

namespace App\Twig;

use App\Service\AccountAccessService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class AccountAccessExtension extends AbstractExtension
{
    public function __construct(
        private AccountAccessService $accountAccessService
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('can_access_features', [$this->accountAccessService, 'canAccessFeatures']),
            new TwigFunction('is_account_active', [$this->accountAccessService, 'isAccountActive']),
            new TwigFunction('is_account_deactivated', [$this->accountAccessService, 'isAccountDeactivated']),
            new TwigFunction('can_manage_tasks', [$this->accountAccessService, 'canManageTasks']),
            new TwigFunction('can_manage_orders', [$this->accountAccessService, 'canManageOrders']),
            new TwigFunction('can_manage_lasers', [$this->accountAccessService, 'canManageLasers']),
            new TwigFunction('can_manage_images', [$this->accountAccessService, 'canManageImages']),
            new TwigFunction('can_manage_fonts', [$this->accountAccessService, 'canManageFonts']),
            new TwigFunction('can_manage_colors', [$this->accountAccessService, 'canManageColors']),
            new TwigFunction('can_manage_products', [$this->accountAccessService, 'canManageProducts']),
            new TwigFunction('can_use_grids', [$this->accountAccessService, 'canUseGrids']),
            new TwigFunction('can_use_jig_generator', [$this->accountAccessService, 'canUseJigGenerator']),
            new TwigFunction('can_manage_api_credentials', [$this->accountAccessService, 'canManageApiCredentials']),
            new TwigFunction('can_manage_file_transfer_credentials',
                [$this->accountAccessService, 'canManageFileTransferCredentials']),
        ];
    }
}
