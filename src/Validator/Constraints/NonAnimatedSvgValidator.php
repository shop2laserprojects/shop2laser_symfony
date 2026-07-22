<?php

namespace App\Validator\Constraints;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class NonAnimatedSvgValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof NonAnimatedSvg) {
            throw new UnexpectedTypeException($constraint, NonAnimatedSvg::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!$value instanceof UploadedFile) {
            return;
        }

        // Only validate SVG files
        if ($value->getMimeType() !== 'image/svg+xml') {
            return;
        }

        // Read the SVG content
        $svgContent = file_get_contents($value->getPathname());

        if ($svgContent === false) {
            return;
        }

        // Check for animation elements
        $animationElements = [
            '<animate',
            '<animateTransform',
            '<animateMotion',
            '<animateColor',
            '<set' // SVG set element can also be used for animation
        ];

        foreach ($animationElements as $element) {
            if (stripos($svgContent, $element) !== false) {
                $this->context->buildViolation($constraint->message)
                    ->addViolation();
                return;
            }
        }

        // Check for CSS animations
        $cssAnimationPatterns = [
            '/@keyframes\s+/i',
            '/animation\s*:/i',
            '/animation-name\s*:/i',
            '/animation-duration\s*:/i',
            '/-webkit-animation\s*:/i',
            '/-moz-animation\s*:/i'
        ];

        foreach ($cssAnimationPatterns as $pattern) {
            if (preg_match($pattern, $svgContent)) {
                $this->context->buildViolation($constraint->message)
                    ->addViolation();
                return;
            }
        }

        // Check for JavaScript
        if (stripos($svgContent, '<script') !== false) {
            $this->context->buildViolation($constraint->message)
                ->addViolation();
            return;
        }

        // Check for event handlers that could trigger animations
        $eventHandlers = [
            'onload=',
            'onclick=',
            'onmouseover=',
            'onmouseout=',
            'onanimationstart=',
            'onanimationend=',
            'ontransitionend='
        ];

        foreach ($eventHandlers as $handler) {
            if (stripos($svgContent, $handler) !== false) {
                $this->context->buildViolation($constraint->message)
                    ->addViolation();
                return;
            }
        }

        // Check for linked images (external image references)
        $linkedImagePatterns = [
            '/<image[^>]+href\s*=\s*["\']https?:\/\/[^"\']+["\'][^>]*>/i',
            '/<image[^>]+xlink:href\s*=\s*["\']https?:\/\/[^"\']+["\'][^>]*>/i',
            '/<image[^>]+href\s*=\s*["\']\/\/[^"\']+["\'][^>]*>/i',
            '/<image[^>]+xlink:href\s*=\s*["\']\/\/[^"\']+["\'][^>]*>/i'
        ];

        foreach ($linkedImagePatterns as $pattern) {
            if (preg_match($pattern, $svgContent)) {
                $this->context->buildViolation($constraint->message)
                    ->addViolation();
                return;
            }
        }
    }
}
