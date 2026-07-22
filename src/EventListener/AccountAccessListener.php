<?php

namespace App\EventListener;

use App\Attribute\RequiresFeatureAccess;
use App\Entity\User;
use App\Service\AccountAccessService;
use Exception;
use ReflectionMethod;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class AccountAccessListener implements EventSubscriberInterface
{
    public function __construct(
        private Security $security,
        private AccountAccessService $accountAccessService
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 10],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $routeName = $request->attributes->get('_route');

        // Skip für nicht authentifizierte Benutzer
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        // Skip für öffentliche Routen
        if ($this->isPublicRoute($routeName)) {
            return;
        }

        // Prüfe ob der User auf die Route zugreifen darf
        if (!$this->accountAccessService->canAccessRoute($routeName)) {
            $response = $this->accountAccessService->createDeactivatedAccountRedirect();
            $event->setResponse($response);
            return;
        }

        // Prüfe RequiresFeatureAccess Attribute
        $controller = $request->attributes->get('_controller');
        if ($controller && $this->hasRequiresFeatureAccessAttribute($controller)) {
            $featureName = $this->getRequiredFeature($controller);
            if (!$this->checkFeatureAccess($featureName)) {
                throw new AccessDeniedException('Access denied: Account deactivated or insufficient permissions');
            }
        }

        // Prüfe spezifische Feature-Zugriffe basierend auf der Route
        if ($this->requiresFeatureAccess($routeName) && !$this->accountAccessService->canAccessFeatures()) {
            $response = $this->accountAccessService->createNoSubscriptionRedirect();
            $event->setResponse($response);
            return;
        }
    }

    private function isPublicRoute(?string $routeName): bool
    {
        $publicRoutes = [
            'app_login',
            'app_register',
            'app_logout',
            'app_forgot_password',
            'app_reset_password',
            'app_verify_email',
            'app_landing',
            'app_pricing',
            'app_help',
            'app_info',
            '_wdt',
            '_profiler',
            '_profiler_search',
            '_profiler_search_bar',
            '_profiler_search_results',
            '_profiler_open_file',
        ];

        return in_array($routeName, $publicRoutes) || str_starts_with($routeName, '_');
    }

    private function requiresFeatureAccess(?string $routeName): bool
    {
        $featureRoutes = [
            'app_task_index',
            'app_task_create',
            'app_task_edit',
            'app_task_delete',
            'app_order_index',
            'app_order_create',
            'app_order_edit',
            'app_order_delete',
            'app_laser_index',
            'app_laser_create',
            'app_laser_edit',
            'app_laser_delete',
            'app_image_index',
            'app_image_create',
            'app_image_edit',
            'app_image_delete',
            'app_font_index',
            'app_font_create',
            'app_font_edit',
            'app_font_delete',
            'app_product_index',
            'app_product_create',
            'app_product_edit',
            'app_product_delete',
            'app_grid_index',
            'app_grid_create',
            'app_grid_edit',
            'app_grid_delete',
            'app_jig_index',
            'app_jig_create',
            'app_jig_edit',
            'app_jig_delete',
        ];

        return in_array($routeName, $featureRoutes) ||
            str_starts_with($routeName, 'app_task_') ||
            str_starts_with($routeName, 'app_order_') ||
            str_starts_with($routeName, 'app_laser_') ||
            str_starts_with($routeName, 'app_image_') ||
            str_starts_with($routeName, 'app_font_') ||
            str_starts_with($routeName, 'app_product_') ||
            str_starts_with($routeName, 'app_grid_') ||
            str_starts_with($routeName, 'app_jig_');
    }

    private function hasRequiresFeatureAccessAttribute(string $controller): bool
    {
        try {
            [$class, $method] = explode('::', $controller);
            $reflectionMethod = new ReflectionMethod($class, $method);
            $attributes = $reflectionMethod->getAttributes(RequiresFeatureAccess::class);
            return !empty($attributes);
        } catch (Exception $e) {
            return false;
        }
    }

    private function getRequiredFeature(string $controller): ?string
    {
        try {
            [$class, $method] = explode('::', $controller);
            $reflectionMethod = new ReflectionMethod($class, $method);
            $attributes = $reflectionMethod->getAttributes(RequiresFeatureAccess::class);

            if (!empty($attributes)) {
                $attribute = $attributes[0];
                $arguments = $attribute->getArguments();
                return $arguments[0] ?? null;
            }
        } catch (Exception $e) {
            return null;
        }

        return null;
    }

    private function checkFeatureAccess(string $featureName): bool
    {
        return match ($featureName) {
            'tasks' => $this->accountAccessService->canManageTasks(),
            'orders' => $this->accountAccessService->canManageOrders(),
            'lasers' => $this->accountAccessService->canManageLasers(),
            'images' => $this->accountAccessService->canManageImages(),
            'fonts' => $this->accountAccessService->canManageFonts(),
            'products' => $this->accountAccessService->canManageProducts(),
            'grids' => $this->accountAccessService->canUseGrids(),
            'jig_generator' => $this->accountAccessService->canUseJigGenerator(),
            'api_credentials' => $this->accountAccessService->canManageApiCredentials(),
            'file_transfer_credentials' => $this->accountAccessService->canManageFileTransferCredentials(),
            default => false,
        };
    }
}
