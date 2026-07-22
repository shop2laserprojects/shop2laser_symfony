<?php

namespace App\Form;

use App\Entity\OrderPosition;
use App\Entity\Product;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class OrderPositionType extends AbstractType
{
    private TokenStorageInterface $tokenStorage;

    public function __construct(TokenStorageInterface $tokenStorage)
    {
        $this->tokenStorage = $tokenStorage;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $this->tokenStorage->getToken()->getUser();

        $builder
            ->add('product_id', EntityType::class, [
                'class' => Product::class,
                'choice_label' => 'name',
                'label' => 'Produkt (enthält alle nötigen Elemente für die Lasergravur)',
                'query_builder' => function (EntityRepository $er) use ($user) {
                    return $er->createQueryBuilder('p')
                        ->where('p.user_id = :user')
                        ->setParameter('user', $user)
                        ->orderBy('p.name', 'ASC');
                },
            ])
            // Add a form listener to add fields for the elements data
            ->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) {
                $orderPosition = $event->getData();
                $form = $event->getForm();

                // Get the elements array
                $elements = $orderPosition->getElements();

                if (!empty($elements)) {
                    // Add fields for each element in the elements array
                    foreach ($elements as $index => $element) {
                        $elementPrefix = "element_{$index}_";

                        $form->add("{$elementPrefix}text", TextType::class, [
                            'label' => "Element #" . ($index + 1) . " Text",
                            'mapped' => false,
                            'data' => $element['text'] ?? '',
                            'required' => false,
                        ]);

                        $form->add("{$elementPrefix}top", NumberType::class, [
                            'label' => "Element #" . ($index + 1) . " Top Position",
                            'mapped' => false,
                            'data' => $element['top'] ?? 0,
                            'required' => false,
                            'html5' => true,
                            'attr' => ['step' => '0.1'],
                        ]);

                        $form->add("{$elementPrefix}font_size", NumberType::class, [
                            'label' => "Element #" . ($index + 1) . " Font Size",
                            'mapped' => false,
                            'data' => $element['font_size'] ?? 12,
                            'required' => false,
                        ]);

                        $form->add("{$elementPrefix}border_distance", NumberType::class, [
                            'label' => "Element #" . ($index + 1) . " Border Distance",
                            'mapped' => false,
                            'data' => $element['border_distance'] ?? 10,
                            'required' => false,
                        ]);

                        $form->add("{$elementPrefix}color", TextType::class, [
                            'label' => "Element #" . ($index + 1) . " Color",
                            'mapped' => false,
                            'data' => $element['color'] ?? '',
                            'required' => false,
                        ]);

                        $form->add("{$elementPrefix}font", TextType::class, [
                            'label' => "Element #" . ($index + 1) . " Font",
                            'mapped' => false,
                            'data' => $element['font'] ?? '',
                            'required' => false,
                        ]);

                        $form->add("{$elementPrefix}alignment", ChoiceType::class, [
                            'label' => "Element #" . ($index + 1) . " Alignment",
                            'mapped' => false,
                            'choices' => [
                                'order.order_position.new.element_alignment_left' => 'left',
                                'order.order_position.new.element_alignment_center' => 'center',
                                'order.order_position.new.element_alignment_right' => 'right'
                            ],
                            'choice_translation_domain' => 'order',
                            'data' => $element['alignment'] ?? 'left',
                            'required' => false,
                        ]);
                    }
                }
            });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => OrderPosition::class,
        ]);
    }
}
