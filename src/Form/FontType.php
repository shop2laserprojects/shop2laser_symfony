<?php

namespace App\Form;

use App\Entity\Font;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class FontType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'font.form.name',
            ])
            ->add('fontFile', FileType::class, [
                'label' => 'font.form.file',
                'mapped' => false,
                'required' => $options['require_font'],
                'constraints' => [
                    new File([
                        'maxSize' => '5M',
                        'mimeTypes' => [
                            'application/x-font-truetype',
                            'application/x-font-ttf',
                            'font/ttf',
                            'application/octet-stream',
                            'application/SIMH-tape-data',
                            'font/sfnt'  // Neuer MIME-Typ hinzugefügt
                        ],
                        'mimeTypesMessage' => 'Bitte laden Sie eine gültige TTF-Datei hoch (max. 5MB)',
                    ]),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Font::class,
            'require_font' => true,
            'translation_domain' => 'font',
        ]);
    }
}