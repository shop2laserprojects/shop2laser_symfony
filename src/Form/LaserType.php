<?php

namespace App\Form;

use App\Config\DeviceType;
use App\Config\OriginPoint;
use App\Config\SvgMode;
use App\Entity\Laser;
use App\Service\LaserManufacturerService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\Regex;

class LaserType extends AbstractType
{
    public function __construct(
        private LaserManufacturerService $manufacturerService
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, [
                'class' => DeviceType::class,
                'label' => 'laser.form.type',
                'choice_label' => function (DeviceType $type): string {
                    return 'laser.form.type_' . $type->value;
                },
                'attr' => [
                    'data-laser-target' => 'typeSelect',
                    'data-action' => 'change->laser#typeChanged',
                ],
            ])
            ->add('name', TextType::class, [
                'label' => 'laser.form.name',
                'constraints' => [
                    new NotBlank(),
                ],
            ])
            ->add('manufacturer', ChoiceType::class, [
                'label' => 'laser.form.manufacturer',
                'choices' => $this->manufacturerService->getManufacturerChoices(),
                'required' => false,
                'placeholder' => 'laser.form.manufacturer_placeholder',
                'attr' => [
                    'data-laser-target' => 'manufacturerSelect',
                    'data-action' => 'change->laser#manufacturerChanged',
                ],
            ])
            ->add('workSurfaceWidth', NumberType::class, [
                'label' => 'laser.form.work_surface_width',
                'constraints' => [
                    new NotBlank(),
                    new Positive(),
                ],
                'html5' => true,
                'scale' => 4,
                'attr' => [
                    'data-laser-target' => 'workSurfaceWidth',
                    'step' => '0.0001',
                    'min' => '0'
                ],
            ])
            ->add('workSurfaceHeight', NumberType::class, [
                'label' => 'laser.form.work_surface_height',
                'constraints' => [
                    new NotBlank(),
                    new Positive(),
                ],
                'html5' => true,
                'scale' => 4,
                'attr' => [
                    'data-laser-target' => 'workSurfaceHeight',
                    'step' => '0.0001',
                    'min' => '0'
                ],
            ])
            ->add('exportFolder', TextType::class, [
                'label' => 'laser.form.export_folder',
                'required' => false,
                'help' => 'laser.form.export_folder_help',
                'attr' => [
                    'data-laser-target' => 'exportFolder',
                    'data-action' => 'input->laser#markExportFolderAsManual',
                    'data-auto-generated' => 'true',
                ],
            ])
            ->add('firmwareVersion', TextType::class, [
                'label' => 'laser.form.firmware_version',
                'required' => false,
                'help' => 'laser.form.firmware_version_help',
                'attr' => [
                    'data-laser-target' => 'firmwareVersionField',
                    'placeholder' => 'z.B. 1.2.3',
                ],
            ])
            ->add('svgMode', EnumType::class, [
                'class' => SvgMode::class,
                'label' => 'laser.form.svg_mode',
                'help' => 'laser.form.svg_mode_help',
            ])
            ->add('originPoint', EnumType::class, [
                'class' => OriginPoint::class,
                'label' => 'laser.form.origin_point',
                'help' => 'laser.form.origin_point_help',
                'choice_label' => function (OriginPoint $origin): string {
                    return 'laser.origin_point.' . $origin->value;
                },
            ]);

        // Event Listener für dynamische Modell-Auswahl und IP-Adresse
        $builder->addEventListener(FormEvents::PRE_SET_DATA, [$this, 'onPreSetData']);
        $builder->addEventListener(FormEvents::PRE_SUBMIT, [$this, 'onPreSubmit']);
    }

    public function onPreSetData(FormEvent $event): void
    {
        $laser = $event->getData();
        $form = $event->getForm();

        $manufacturer = $laser ? $laser->getManufacturer() : null;
        $this->addModelField($form, $manufacturer);
        $this->addIpAddressField($form, $manufacturer);
    }

    public function onPreSubmit(FormEvent $event): void
    {
        $data = $event->getData();
        $form = $event->getForm();

        $manufacturer = $data['manufacturer'] ?? null;
        $this->addModelField($form, $manufacturer);
        $this->addIpAddressField($form, $manufacturer);

        // Nur das Firmware-Feld und IP-Adresse validieren/verarbeiten wenn Epilog
        if ($manufacturer !== 'epilog') {
            if (isset($data['firmwareVersion'])) {
                $data['firmwareVersion'] = null;
            }
            if (isset($data['ipAddress'])) {
                $data['ipAddress'] = null;
            }
            $event->setData($data);
        }
    }

    private function addModelField(FormInterface $form, ?string $manufacturer): void
    {
        $modelChoices = [];

        if ($manufacturer) {
            $modelChoices = $this->manufacturerService->getModelChoicesForManufacturer($manufacturer);
        }

        $form->add('model', ChoiceType::class, [
            'label' => 'laser.form.model',
            'choices' => $modelChoices,
            'required' => false,
            'placeholder' => 'laser.form.model_placeholder',
            'attr' => [
                'data-laser-target' => 'modelSelect',
                'data-action' => 'change->laser#modelChanged',
            ],
        ]);
    }

    private function addIpAddressField(FormInterface $form, ?string $manufacturer): void
    {
        // Only add IP address field for Epilog lasers
        if ($manufacturer === 'epilog') {
            $form->add('ipAddress', TextType::class, [
                'label' => 'laser.form.ip_address',
                'required' => false,
                'help' => 'laser.form.ip_address_help',
                'attr' => [
                    'data-laser-target' => 'ipAddressField',
                    'placeholder' => '192.168.1.100',
                ],
                'constraints' => [
                    new Regex([
                        'pattern' => '/^(([0-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-5])\.){3}([0-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-5])$/',
                        'message' => 'laser.validation.invalid_ip_address',
                    ]),
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Laser::class,
            'translation_domain' => 'laser',
        ]);
    }
}
