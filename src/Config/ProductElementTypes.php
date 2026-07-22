<?php

namespace App\Config;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

enum ProductElementTypes: string implements TranslatableInterface
{
    case Text = 'text';
    case Image = 'image';
    case TextWithImage = 'text_with_image';
    case Slot = 'slot';
    case AmazonSvg = 'amazon_svg';


    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return match ($this) {
            self::Text => $translator->trans('product_element_type.text', domain: 'product_element', locale: $locale),
            self::Image => $translator->trans('product_element_type.image', domain: 'product_element', locale: $locale),
            self::TextWithImage => $translator->trans('product_element_type.text_with_image', domain: 'product_element',
                locale: $locale),
            self::Slot => $translator->trans('product_element_type.slot', domain: 'product_element', locale: $locale),
            self::AmazonSvg => $translator->trans(
                'product_element_type.amazon_svg',
                domain: 'product_element',
                locale: $locale
            ),
        };
    }
}
