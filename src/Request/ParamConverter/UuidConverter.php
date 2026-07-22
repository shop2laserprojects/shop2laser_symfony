<?php

namespace App\Request\ParamConverter;

use App\Service\UuidService;
use Doctrine\ORM\EntityManagerInterface;
use ReflectionClass;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\ParamConverter;
use Sensio\Bundle\FrameworkExtraBundle\Request\ParamConverter\ParamConverterInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Convert a UUID parameter to an entity.
 */
class UuidConverter implements ParamConverterInterface
{
    private EntityManagerInterface $entityManager;
    private Security $security;
    private UuidService $uuidService;

    public function __construct(
        EntityManagerInterface $entityManager,
        Security $security,
        UuidService $uuidService
    ) {
        $this->entityManager = $entityManager;
        $this->security = $security;
        $this->uuidService = $uuidService;
    }

    /**
     * {@inheritdoc}
     */
    public function apply(Request $request, ParamConverter $configuration)
    {
        $param = $configuration->getName();
        $uuid = $request->attributes->get($param);

        if (!$uuid) {
            return false;
        }

        // If it's a numeric ID, use the default converter
        if (is_numeric($uuid)) {
            return false;
        }

        // Validate UUID format
        if (!$this->uuidService->isValidUuid($uuid)) {
            return false;
        }

        // Extract entity class from configuration
        $class = $configuration->getClass();

        // Find entity by UUID
        $repository = $this->entityManager->getRepository($class);

        // Use findOneByUuid method if it exists
        if (method_exists($repository, 'findOneByUuid')) {
            $entity = $repository->findOneByUuid($uuid);
        } else {
            $entity = $repository->findOneBy(['uuid' => $uuid]);
        }

        if (null === $entity) {
            throw new NotFoundHttpException(sprintf('%s object with UUID "%s" not found.', $class, $uuid));
        }

        // Check if the entity belongs to the current user
        $user = $this->security->getUser();
        $entityUser = null;

        if (method_exists($entity, 'getUserId')) {
            $entityUser = $entity->getUserId();
        } elseif (method_exists($entity, 'getUser')) {
            $entityUser = $entity->getUser();
        }

        if ($entityUser && $entityUser->getUuid() !== $user->getUuid() && !$this->security->isGranted('ROLE_ADMIN')) {
            throw new NotFoundHttpException(sprintf('%s object with UUID "%s" not found.', $class, $uuid));
        }

        $request->attributes->set($param, $entity);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function supports(ParamConverter $configuration)
    {
        if (null === $configuration->getClass()) {
            return false;
        }

        // Check if the entity class has a uuid property
        $class = $configuration->getClass();
        $reflectionClass = new ReflectionClass($class);

        return $reflectionClass->hasProperty('uuid');
    }
}
