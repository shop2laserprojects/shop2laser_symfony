<?php

namespace App\Config;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum GridOrientations: string implements TranslatableInterface
{
    case Horizontal = 'horizontal';
    case Vertical = 'vertical';


    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Horizontal => $translator->trans('grid.orientation.horizontal', domain: 'grid', locale: $locale),
            self::Vertical => $translator->trans('grid.orientation.vertical', domain: 'grid', locale: $locale),
        };
    }
}
