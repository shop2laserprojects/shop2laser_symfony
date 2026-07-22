<?php

namespace App\Form;

use App\Entity\ProductChannel;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProductChannelType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('channel', ChoiceType::class, [
                'choices' => [
                    'order.channels.amazon' => 'amazon',
                    'order.channels.shopify' => 'shopify',
                    'order.channels.etsy' => 'etsy'
                ],
                'choice_translation_domain' => 'order',
                'label' => 'product.form.channel',
                'placeholder' => 'product.form.channel_placeholder',
                'translation_domain' => 'product',
            ])
            ->add('external_id', TextType::class, [
                'required' => true,
                'label' => 'product.form.channel_external_id_generic',
                'translation_domain' => 'product',
            ])
            ->add('external_article_number', TextType::class, [
                'required' => false,
                'label' => 'product.form.channel_external_article_number_generic',
                'translation_domain' => 'product',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProductChannel::class,
        ]);
    }
}
