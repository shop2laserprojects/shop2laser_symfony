<?php

namespace App\Service\Epilog;

use App\Config\EpilogGenerator;
use App\Entity\Laser;
use App\Repository\ColorRepository;
use App\Service\Epilog\ConfigBuilder\AbstractEpilogConfigBuilder;
use App\Service\Epilog\ConfigBuilder\FusionConfigBuilder;
use App\Service\Epilog\ConfigBuilder\G2ConfigBuilder;
use App\Service\Epilog\ConfigBuilder\LegacyConfigBuilder;
use App\Service\Epilog\ConfigBuilder\ProcessesConfigBuilder;
use App\Service\LaserManufacturerService;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

class EpilogConfigFactory
{
    private LaserManufacturerService $laserManufacturerService;
    private ColorRepository $colorRepository;
    private LoggerInterface $logger;
    private TranslatorInterface $translator;

    public function __construct(
        LaserManufacturerService $laserManufacturerService,
        ColorRepository $colorRepository,
        LoggerInterface $logger,
        TranslatorInterface $translator
    ) {
        $this->laserManufacturerService = $laserManufacturerService;
        $this->colorRepository = $colorRepository;
        $this->logger = $logger;
        $this->translator = $translator;
    }

    /**
     * Erstellt den passenden ConfigBuilder basierend auf dem Laser-Modell
     */
    public function createBuilder(Laser $laser): AbstractEpilogConfigBuilder
    {
        $manufacturer = $laser->getManufacturer();
        $model = $laser->getModel();

        if (!$manufacturer || !$model) {
            $this->logger->warning('Laser has no manufacturer or model, using Processes generator as default');
            return $this->createProcessesBuilder();
        }

        $generatorType = $this->laserManufacturerService->getEpilogGenerator($manufacturer, $model);

        if (!$generatorType) {
            $this->logger->warning('No Epilog generator found for model, using Processes as default', [
                'manufacturer' => $manufacturer,
                'model' => $model
            ]);
            return $this->createProcessesBuilder();
        }

        return match ($generatorType) {
            'Processes' => $this->createProcessesBuilder(),
            'G2' => $this->createG2Builder(),
            'Fusion' => $this->createFusionBuilder(),
            'Legacy' => $this->createLegacyBuilder(),
            default => throw new RuntimeException('Unknown Epilog generator type: ' . $generatorType)
        };
    }

    private function createProcessesBuilder(): ProcessesConfigBuilder
    {
        return new ProcessesConfigBuilder(
            $this->colorRepository,
            $this->logger,
            $this->translator
        );
    }

    private function createG2Builder(): G2ConfigBuilder
    {
        return new G2ConfigBuilder(
            $this->colorRepository,
            $this->logger,
            $this->translator
        );
    }

    private function createFusionBuilder(): FusionConfigBuilder
    {
        return new FusionConfigBuilder(
            $this->colorRepository,
            $this->logger,
            $this->translator
        );
    }

    private function createLegacyBuilder(): LegacyConfigBuilder
    {
        return new LegacyConfigBuilder(
            $this->colorRepository,
            $this->logger,
            $this->translator
        );
    }
}
