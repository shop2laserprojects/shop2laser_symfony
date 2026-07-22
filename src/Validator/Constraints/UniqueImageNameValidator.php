<?php

namespace App\Validator\Constraints;

use App\Entity\Image;
use App\Repository\ImageRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class UniqueImageNameValidator extends ConstraintValidator
{
    public function __construct(
        private ImageRepository $imageRepository,
        private Security $security
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueImageName) {
            throw new UnexpectedTypeException($constraint, UniqueImageName::class);
        }

        if (!$value instanceof Image) {
            throw new UnexpectedTypeException($value, Image::class);
        }

        $user = $this->security->getUser();
        if (!$user) {
            return;
        }

        $name = $value->getName();
        if (!$name) {
            return;
        }

        $excludeUuid = $value->getUuid();
        
        if ($this->imageRepository->isNameExistsForUser($name, $user, $excludeUuid)) {
            if ($constraint->autoGenerate) {
                // Automatisch einen eindeutigen Namen generieren
                $uniqueName = $this->imageRepository->generateUniqueName($name, $user, $excludeUuid);
                $value->setName($uniqueName);
            } else {
                // Validierungsfehler ausgeben
                $this->context->buildViolation($constraint->message)
                    ->atPath('name')
                    ->setTranslationDomain('image')
                    ->addViolation();
            }
        }
    }
}
