<?php

namespace App\Config;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum OrderStatuses: string implements TranslatableInterface
{
    case ToProcess = 'toProcess';
    case PartiallyProcessed = 'partiallyProcessed';
    case Processed = 'processed';
    case Skipped = 'skipped';


    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::ToProcess => $translator->trans('order.status.toProcess', domain: 'order', locale: $locale),
            self::PartiallyProcessed => $translator->trans('order.status.partiallyProcessed', domain: 'order',
                locale: $locale),
            self::Processed => $translator->trans('order.status.processed', domain: 'order', locale: $locale),
            self::Skipped => $translator->trans('order.status.skipped', domain: 'order', locale: $locale),
        };
    }
}
