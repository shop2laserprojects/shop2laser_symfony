<?php

namespace App\Form;

use App\Config\GridOrientations;
use App\Entity\Grid;
use App\Entity\Laser;
use App\Entity\Product;
use App\Repository\LaserRepository;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

class GridType extends AbstractType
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
            ->add('work_surface_width')
            ->add('work_surface_height')
            ->add('start_margin_top', NumberType::class, [
                
                'html5' => true,
                'attr' => [
                    'step' => 'any',
                    'min' => '2',
                    'max' => '3000'
                ]
            ])
            ->add('start_margin_left', NumberType::class, [
                
                'html5' => true,
                'attr' => [
                    'step' => 'any',
                    'min' => '2',
                    'max' => '3000'
                ]
            ])
            ->add('columns_max', IntegerType::class, [
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'grid.validation.columns_max_required'
                    ]),
                    new Assert\Range([
                        'min' => 1,
                        'minMessage' => 'grid.validation.columns_max_min',
                        'invalidMessage' => 'grid.validation.columns_max_invalid'
                    ])
                ],
                'attr' => [
                    'min' => 1,
                    'required' => true
                ]
            ])
            ->add('rows_max', IntegerType::class, [
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'grid.validation.rows_max_required'
                    ]),
                    new Assert\Range([
                        'min' => 1,
                        'minMessage' => 'grid.validation.rows_max_min',
                        'invalidMessage' => 'grid.validation.rows_max_invalid'
                    ])
                ],
                'attr' => [
                    'min' => 1,
                    'required' => true
                ]
            ])
            ->add('column_margin', NumberType::class, [
                
                'html5' => true,
                'attr' => [
                    'step' => 'any',
                    'min' => '2',
                    'max' => '3000'
                ]
            ])
            ->add('row_margin', NumberType::class, [
                
                'html5' => true,
                'attr' => [
                    'step' => 'any',
                    'min' => '2',
                    'max' => '3000'
                ]
            ])
            ->add('product_orientation', EnumType::class, ['class' => GridOrientations::class])
            ->add('notes', TextareaType::class, [
                'required' => false,
                'attr' => [
                    'rows' => 1,
                    'placeholder' => 'grid.form.notes_placeholder'
                ]
            ])
            ->add('laser_id', EntityType::class, [
                'class' => Laser::class,
                'choice_label' => function (Laser $laser) {
                    $width = $this->getUser()->getUnitSystem() === 'imperial' 
                        ? number_format($laser->getWorkSurfaceWidth() / 25.4, 4)
                        : $laser->getWorkSurfaceWidth();
                    
                    $height = $this->getUser()->getUnitSystem() === 'imperial'
                        ? number_format($laser->getWorkSurfaceHeight() / 25.4, 4)
                        : $laser->getWorkSurfaceHeight();

                    $unit = $this->getUser()->getUnitSystem() === 'imperial' ? 'in' : 'mm';
                    
                    return sprintf(
                        '%s (%s × %s %s)',
                        $laser->getName(),
                        $width,
                        $height,
                        $unit
                    );
                },
                'required' => false,
                'placeholder' => 'grid.form.laser_placeholder',
                'translation_domain' => 'grid',
                'query_builder' => function (LaserRepository $laserRepository) {
                    return $laserRepository->createQueryBuilder('l')
                        ->where('l.user_id = :user')
                        ->setParameter('user', $this->getUser())
                        ->orderBy('l.name', 'ASC');
                },
                'choice_attr' => function (Laser $laser) {
                    return [
                        'data-width' => $laser->getWorkSurfaceWidth(),
                        'data-height' => $laser->getWorkSurfaceHeight()
                    ];
                },
            ])
            ->add('product_id', EntityType::class, [
                'class' => Product::class,
                'choice_label' => function (Product $product) {
                    return $product->getName();
                },
                'multiple' => true,
                'required' => false,
                'query_builder' => function (ProductRepository $productRepository) {
                    return $productRepository->createQueryBuilder('p')
                        ->where('p.user_id = :user')
                        ->andWhere('p.width > 0')
                        ->andWhere('p.height > 0')
                        ->setParameter('user', $this->getUser());
                },
                'choice_attr' => function (Product $product, $key, $value) {
                    return [
                        'data-width' => $product->getWidth(),
                        'data-height' => $product->getHeight(),
                        'data-name' => $product->getName()
                    ];
                },
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Grid::class,
        ]);
    }
}