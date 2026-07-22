<?php

namespace App\Service\Epilog\ConfigBuilder;

use App\Entity\Color;
use App\Entity\Laser;
use App\Entity\Task;
use App\Entity\User;

class G2ConfigBuilder extends AbstractEpilogConfigBuilder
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
            'processes' => $processes
        ];
    }

    protected function createProcessFromColor(Color $color, string $hexColor): ?array
    {
        // G2 unterstützt nur Vector/Hatch, keine Engrave Prozesse
        if (!$color->isVector()) {
            $this->logger->warning('G2 does not support engrave processes, skipping color: ' . $hexColor);
            return null;
        }

        // Vector/Schneiden
        return [
            '_of' => 'vector_process',
            'name' => $color->getName(),
            'filter' => [
                '_of' => 'color_filter',
                'colors' => [$hexColor]
            ],
            'cycles' => $color->getCycles() ?: 1,
            'speed' => (float)($color->getSpeed() ?: 100),
            'power' => (float)($color->getPower() ?: 10),
            'frequency' => $this->convertHzToPercent($color->getFrequency()),
            'vector_sorting' => 'optimize',
            'laser_type' => 'fiber'
        ];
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
            'speed' => 100.0,
            'power' => 10.0,
            'frequency' => 100.0,
            'vector_sorting' => 'optimize',
            'laser_type' => 'fiber'
        ];
    }
}
