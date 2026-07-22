<?php

namespace App\Form;

use App\Entity\Image;
use App\Validator\Constraints\NonAnimatedSvg;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class ImageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'image.form.name',
            ])
            ->add('imageFile', FileType::class, [
                'label' => 'image.form.file',
                'mapped' => false,
                'required' => $options['require_image'],
                'constraints' => [
                    new File([
                        'maxSize' => '2M',
                        'mimeTypes' => [
                            'image/svg+xml',
                        ],
                        'mimeTypesMessage' => 'Please upload a valid SVG file (max. 2MB)',
                    ]),
                    new NonAnimatedSvg(),
                ],
            ])
            ->add('preserveOriginalColor', CheckboxType::class, [
                'label' => 'image.form.preserve_original_color',
                'help' => 'image.form.preserve_original_color_hint',
                'required' => false,
                'attr' => [
                    'class' => 'rounded border-gray-300 text-blue-600 shadow-sm focus:border-blue-300 focus:ring focus:ring-blue-200 focus:ring-opacity-50'
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Image::class,
            'require_image' => true,
            'translation_domain' => 'image',
        ]);
    }
}
