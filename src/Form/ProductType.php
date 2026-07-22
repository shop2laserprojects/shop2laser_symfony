<?php

namespace App\Form;

use App\Entity\Product;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\User\UserInterface;

class ProductType extends AbstractType
{
    private Security $security;

    public function __construct(Security $security)
    {
        $this->security = $security;
    }

    private function getUser(): UserInterface
    {
        return $this->security->getUser();
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name')
            ->add('width', NumberType::class, [
                'scale' => 4,
                'html5' => true,
                'attr' => ['step' => '0.0001', 'min' => '0', 'placeholder' => '0.0000'],
                'translation_domain' => false
            ])
            ->add('height', NumberType::class, [
                'scale' => 4,
                'html5' => true,
                'attr' => ['step' => '0.0001', 'min' => '0', 'placeholder' => '0.0000'],
                'translation_domain' => false
            ])
            ->add('sides', ChoiceType::class, [
                'choices' => [
                    '1' => 1,
                    '2' => 2,
                    '3' => 3,
                    '4' => 4,
                    '5' => 5,
                    '6' => 6,
                ],
                'choice_translation_domain' => false,
                'required' => true,
            ])
            ->add('sku', TextType::class, [
                'required' => false,
                'label' => 'product.form.sku',
            ])
            ->add('productChannels', CollectionType::class, [
                'entry_type' => ProductChannelType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'required' => false,
                'label' => false,
            ])
            ->add('notes', TextareaType::class, [
                'required' => false,
                'attr' => [
                    'rows' => 1,
                ],
            ])
            ->add('elements', HiddenType::class, [
                'required' => false,
            ]);

        $builder->get('elements')->addModelTransformer(new CallbackTransformer(
            function (?array $elementsAsArray) {
                return $elementsAsArray ? json_encode($elementsAsArray) : '[]';
            },
            function (string $elementsAsJson) {
                return $elementsAsJson ? json_decode($elementsAsJson, true) : [];
            }
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Product::class,
            'allow_extra_fields' => true,
        ]);
    }
}
