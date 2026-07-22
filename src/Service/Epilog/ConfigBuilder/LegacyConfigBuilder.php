<?php

namespace App\Service\Epilog\ConfigBuilder;

use App\Entity\Color;
use App\Entity\Laser;
use App\Entity\Task;
use App\Entity\User;

class LegacyConfigBuilder extends AbstractEpilogConfigBuilder
{
    public function buildConfig(
        Task $task,
        Laser $laser,
        User $user,
        string $svgContent,
        int $side = 1
    ): array {
        $usedColors = $this->extractColorsFromSvg($svgContent);
        $colorMap = $this->getUserColorMap($user);
        $processes = $this->createProcessesFromColors($usedColors, $colorMap, $user);

        // Wenn keine Prozesse gefunden, Standard-Prozess erstellen
        if (empty($processes)) {
            $processes[] = $this->createDefaultProcess();
        }

        $taskNumber = $task->getTaskNumber() ?: $task->getUuid();
        $jobName = $this->translator->trans('epilog.job.name_with_side', [
            '%task%' => $taskNumber,
            '%side%' => $side
        ], 'epilog');

        return [
            'job_name' => $jobName,
            'copies' => 1,
            'autofocus' => false,
            'engrave_resolution' => 400,
            'engrave_direction' => 'down',
            'processes' => $processes
        ];
    }

    public function buildConfigForJig(
        $grid,
        Laser $laser,
        User $user,
        string $svgContent,
        string $jigColor,
        string $numberingColor
    ): array {
        $usedColors = $this->extractColorsFromSvg($svgContent);
        $colorMap = $this->getUserColorMap($user);
        $processes = $this->createProcessesFromColors($usedColors, $colorMap, $user);

        // Wenn keine Prozesse gefunden, Standard-Prozess erstellen
        if (empty($processes)) {
            $processes[] = $this->createDefaultProcess();
        }

        $jobName = 'Jig_' . $grid->getName();

        return [
            'job_name' => $jobName,
            'copies' => 1,
            'autofocus' => false,
            'engrave_resolution' => 400,
            'engrave_direction' => 'down',
            'processes' => $processes
        ];
    }

    protected function createProcessFromColor(Color $color, string $hexColor): ?array
    {
        if ($color->isVector()) {
            // Vector/Schneiden - Frequency in Hz!
            return [
                '_of' => 'vector_process',
                'name' => $color->getName(),
                'filter' => [
                    '_of' => 'color_filter',
                    'colors' => [$hexColor]
                ],
                'cycles' => $color->getCycles() ?: 1,
                'speed' => $color->getSpeed() ?: 100,
                'power' => $color->getPower() ?: 10,
                'frequency' => max(10, min(5000, $color->getFrequency() ?: 5000)),
                'vector_sorting' => 'optimize',
                'laser_type' => 'co2',
                'air_assist' => $color->isAirAssist() ?? false
            ];
        } else {
            // Engrave/Gravieren (keine per-process resolution, global!)
            return [
                '_of' => 'engrave_process',
                'name' => $color->getName(),
                'speed' => $color->getSpeed() ?: 100,
                'power' => $color->getPower() ?: 10,
                'air_assist' => $color->isAirAssist() ?? false,
                'cycles' => $color->getCycles() ?: 1,
                'laser_type' => 'co2',
                'filter' => [
                    '_of' => 'color_filter',
                    'colors' => [$hexColor]
                ],
                'dithering' => 'standard',
                'precision_sync' => false
            ];
        }
    }

    protected function createDefaultProcess(): array
    {
        return [
            '_of' => 'vector_process',
            'name' => 'Standard',
            'filter' => [
                '_of' => 'color_filter',
                'colors' => ['#000000']
            ],
            'cycles' => 1,
            'speed' => 100,
            'power' => 10,
            'frequency' => 5000,
            'vector_sorting' => 'optimize',
            'laser_type' => 'co2',
            'air_assist' => false
        ];
    }
}
