<?php

namespace App\Form;

use App\Config\FileTransferTypes;
use App\Entity\FileTransferCredential;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

class FileTransferCredentialType extends AbstractType
{
    private TranslatorInterface $translator;

    public function __construct(TranslatorInterface $translator)
    {
        $this->translator = $translator;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', ChoiceType::class, [
                'label' => $this->translator->trans('profile.file_transfer.type', [], 'profile'),
                'choices' => FileTransferTypes::getAvailableTypes(),
                'placeholder' => $this->translator->trans('profile.file_transfer.please_select', [], 'profile'),
                'required' => true,
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => $this->translator->trans('profile.active', [], 'profile'),
                'required' => false,
            ])
            ->add('server', TextType::class, [
                'label' => $this->translator->trans('profile.file_transfer.server', [], 'profile'),
                'required' => true,
            ])
            ->add('username', TextType::class, [
                'label' => $this->translator->trans('profile.file_transfer.username', [], 'profile'),
                'required' => true,
            ])
            ->add('password', PasswordType::class, [
                'label' => $this->translator->trans('profile.file_transfer.password', [], 'profile'),
                'required' => false,
                'empty_data' => '',
                'attr' => ['autocomplete' => 'new-password'],
                'always_empty' => false,
            ])
            ->add('basePath', TextType::class, [
                'label' => $this->translator->trans('profile.file_transfer.base_path', [], 'profile'),
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => FileTransferCredential::class,
            'translation_domain' => 'profile',
        ]);
    }
}
