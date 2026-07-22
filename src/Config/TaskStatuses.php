<?php

namespace App\Config;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum TaskStatuses: string implements TranslatableInterface
{
    case ToProcess = 'toProcess';
    case Processed = 'processed';
    case Transferred = 'transferred';


    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::ToProcess => $translator->trans('task.status.toProcess', domain: 'task', locale: $locale),
            self::Processed => $translator->trans('task.status.processed', domain: 'task', locale: $locale),
            self::Transferred => $translator->trans('task.status.transferred', domain: 'task', locale: $locale)
        };
    }
}
