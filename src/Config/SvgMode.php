<?php

namespace App\Config;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum SvgMode: string implements TranslatableInterface
{
    case DPI_72 = 'dpi_72';
    case DPI_96 = 'dpi_96';
    case TRANSFORM = 'transform';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::DPI_72 => $translator->trans('laser.svg_mode.dpi_72', domain: 'laser', locale: $locale),
            self::DPI_96 => $translator->trans('laser.svg_mode.dpi_96', domain: 'laser', locale: $locale),
            self::TRANSFORM => $translator->trans('laser.svg_mode.transform', domain: 'laser', locale: $locale),
        };
    }

}
