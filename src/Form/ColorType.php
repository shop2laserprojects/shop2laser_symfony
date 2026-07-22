<?php

namespace App\Form;

use App\Entity\Color;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType as HtmlColorType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ColorType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isEditMode = $options['is_edit_mode'] ?? false;
        $color = $builder->getData();
        $isSystemColor = $color && $color->isSystem();

        // Code und HexValue nur für System-Farben im Edit-Modus deaktivieren
        $disableCodeAndHex = $isEditMode && $isSystemColor;
        
        $builder
            ->add('code', TextType::class, [
                'label' => 'color.form.code',
                'attr' => [
                    'maxlength' => 10,
                    'placeholder' => 'color.form.code_placeholder',
                    'readonly' => $disableCodeAndHex
                ],
                'disabled' => $disableCodeAndHex,
                'help' => 'color.form.code_help'
            ])
            ->add('name', TextType::class, [
                'label' => 'color.form.name',
                'attr' => [
                    'maxlength' => 50,
                    'placeholder' => 'color.form.name_placeholder'
                ]
            ])
            ->add('hexValue', TextType::class, [
                'label' => 'color.form.hex_value',
                'attr' => [
                    'maxlength' => 7,
                    'placeholder' => '#000000',
                    'readonly' => $disableCodeAndHex
                ],
                'disabled' => $disableCodeAndHex,
                'help' => 'color.form.hex_value_help'
            ])
            ->add('isVector', ChoiceType::class, [
                'label' => 'color.form.type',
                'choices' => [
                    'color.form.type_engrave' => false,
                    'color.form.type_vector' => true,
                ],
                'expanded' => false,
                'multiple' => false,
                'data' => false, // Default to Gravur (false)
                'attr' => [
                    'class' => 'w-full p-2 rounded-lg border border-gray-300 bg-white text-gray-900 shadow-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500'
                ],
                'help' => 'color.form.type_help'
            ])
            ->add('speed', IntegerType::class, [
                'label' => 'color.form.speed',
                'required' => false,
                'attr' => [
                    'min' => 0,
                    'max' => 100,
                    'placeholder' => 'color.form.speed_placeholder'
                ],
                'help' => 'color.form.speed_help'
            ])
            ->add('power', IntegerType::class, [
                'label' => 'color.form.power',
                'required' => false,
                'attr' => [
                    'min' => 0,
                    'max' => 100,
                    'placeholder' => 'color.form.power_placeholder'
                ],
                'help' => 'color.form.power_help'
            ])
            ->add('frequency', IntegerType::class, [
                'label' => 'color.form.frequency',
                'required' => false,
                'attr' => [
                    'min' => 0,
                    'max' => 5000,
                    'placeholder' => 'color.form.frequency_placeholder'
                ],
                'help' => 'color.form.frequency_help'
            ])
            ->add('resolution', IntegerType::class, [
                'label' => 'color.form.resolution',
                'required' => false,
                'attr' => [
                    'min' => 0,
                    'max' => 1200,
                    'placeholder' => 'color.form.resolution_placeholder'
                ],
                'help' => 'color.form.resolution_help'
            ])
            ->add('airAssist', CheckboxType::class, [
                'label' => 'color.form.air_assist',
                'required' => false,
                'help' => 'color.form.air_assist_help'
            ])
            ->add('cycles', IntegerType::class, [
                'label' => 'color.form.cycles',
                'required' => true,
                'attr' => [
                    'min' => 1,
                    'max' => 100,
                    'placeholder' => 'color.form.cycles_placeholder'
                ],
                'help' => 'color.form.cycles_help'
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Color::class,
            'translation_domain' => 'color',
            'is_edit_mode' => false,
        ]);
    }
}
