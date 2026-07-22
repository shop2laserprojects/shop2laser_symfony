<?php

namespace App\Validator\Constraints;

use App\Entity\Font;
use App\Repository\FontRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class UniqueFontNameValidator extends ConstraintValidator
{
    public function __construct(
        private FontRepository $fontRepository,
        private Security $security
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueFontName) {
            throw new UnexpectedTypeException($constraint, UniqueFontName::class);
        }

        if (!$value instanceof Font) {
            throw new UnexpectedTypeException($value, Font::class);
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
        
        if ($this->fontRepository->isNameExistsForUser($name, $user, $excludeUuid)) {
            if ($constraint->autoGenerate) {
                // Automatisch einen eindeutigen Namen generieren
                $uniqueName = $this->fontRepository->generateUniqueName($name, $user, $excludeUuid);
                $value->setName($uniqueName);
            } else {
                // Validierungsfehler ausgeben
                $this->context->buildViolation($constraint->message)
                    ->atPath('name')
                    ->setTranslationDomain('font')
                    ->addViolation();
            }
        }
    }
}
