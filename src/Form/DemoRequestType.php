<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

class DemoRequestType extends AbstractType
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Prepare translated choices
        $choices = [
            $this->translator->trans('demo.form.company_size_choices.1-10', [], 'demo') => '1-10',
            $this->translator->trans('demo.form.company_size_choices.11-50', [], 'demo') => '11-50',
            $this->translator->trans('demo.form.company_size_choices.51-200', [], 'demo') => '51-200',
            $this->translator->trans('demo.form.company_size_choices.201-500', [], 'demo') => '201-500',
            $this->translator->trans('demo.form.company_size_choices.500+', [], 'demo') => '500+',
        ];

        $builder
            ->add('firstName', TextType::class, [
                'label' => 'demo.form.first_name',
                'translation_domain' => 'demo',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(['min' => 2, 'max' => 50]),
                ],
                'attr' => [
                    'class' => 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500',
                ],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'demo.form.last_name',
                'translation_domain' => 'demo',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(['min' => 2, 'max' => 50]),
                ],
                'attr' => [
                    'class' => 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500',
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'demo.form.email',
                'translation_domain' => 'demo',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Email(),
                ],
                'attr' => [
                    'class' => 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500',
                ],
            ])
            ->add('phone', TelType::class, [
                'label' => 'demo.form.phone',
                'translation_domain' => 'demo',
                'required' => false,
                'attr' => [
                    'class' => 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500',
                ],
            ])
            ->add('company', TextType::class, [
                'label' => 'demo.form.company',
                'translation_domain' => 'demo',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Length(['min' => 2, 'max' => 100]),
                ],
                'attr' => [
                    'class' => 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500',
                ],
            ])
            ->add('companySize', ChoiceType::class, [
                'label' => $this->translator->trans('demo.form.company_size', [], 'demo'),
                'choices' => $choices,
                'placeholder' => $this->translator->trans('demo.form.company_size_placeholder', [], 'demo'),
                'attr' => [
                    'class' => 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500',
                ],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'demo.form.message',
                'translation_domain' => 'demo',
                'required' => false,
                'attr' => [
                    'class' => 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500',
                    'rows' => 4,
                ],
            ])
            // Honeypot field
            ->add('website', HiddenType::class, [
                'required' => false,
                'mapped' => false,
                'attr' => [
                    'style' => 'display:none !important',
                    'tabindex' => '-1',
                    'autocomplete' => 'off',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
