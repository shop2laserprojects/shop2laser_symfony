<?php

namespace App\Service;

use App\Config\DeviceType;
use App\Config\GridOrientations;
use App\Config\OriginPoint;
use App\Entity\Grid;
use App\Entity\Product;
use App\Entity\Task;
use App\Service\ElementRenderer\ElementRendererRegistry;
use App\Service\ColorService;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TCPDF;
use TCPDF_FONTS;

class DocumentGenerationService
{
    private EntityManagerInterface $entityManager;
    private ParameterBagInterface $parameterBag;
    private SvgGenerationService $svgGenerationService;
    private ElementRendererRegistry $elementRendererRegistry;
    private TranslatorInterface $translator;
    private ColorService $colorService;

    public function __construct(
        EntityManagerInterface $entityManager,
        ParameterBagInterface $parameterBag,
        SvgGenerationService $svgGenerationService,
        ElementRendererRegistry $elementRendererRegistry,
        TranslatorInterface $translator,
        ColorService $colorService
    ) {
        $this->entityManager = $entityManager;
        $this->parameterBag = $parameterBag;
        $this->svgGenerationService = $svgGenerationService;
        $this->elementRendererRegistry = $elementRendererRegistry;
        $this->translator = $translator;
        $this->colorService = $colorService;
    }

    /**
     * Generiert den SVG-Inhalt für einen Task für eine bestimmte Seite
     *
     * @param Task $task Der Task
     * @param int $side Die Seitennummer (1-4)
     * @param bool $isPreview Vorschaumodus aktivieren
     * @return string SVG-Inhalt
     */
    public function generateTaskSvg(Task $task, int $side = 1, bool $isPreview = false): string
    {
        $grid = $task->getGridId();
        if ($grid === null) {
            throw new RuntimeException('Task hat kein Grid zugewiesen');
        }

        // SVG-Modus vom zugehörigen Laser setzen, falls vorhanden
        $laser = $grid->getLaserId();
        if ($laser !== null) {
            $this->svgGenerationService->setSvgMode($laser->getSvgMode());
        }

        // Origin Point bestimmen (Standard: TOP_LEFT)
        $isBottomRight = ($laser !== null && $laser->getOriginPoint() === OriginPoint::BOTTOM_RIGHT);

        $orderPositions = $task->getOrderPositions();

        // SVG-Header erstellen
        $svg = $this->svgGenerationService->createSvgHeader($grid);

        if (!EpilogPrintService::isEpilogLaser($laser) || $isPreview) {
            // Arbeitsbereich zeichnen
            $svg .= $this->svgGenerationService->createRect(
                0,
                0,
                $grid->getWorkSurfaceWidth(),
                $grid->getWorkSurfaceHeight(),
                'green'
            );
        }

        // Positionen für die Elemente berechnen
        $row = 1;
        $column = 1;
        $x = $grid->getStartMarginLeft();

        foreach ($orderPositions as $orderPosition) {
            /** @var Product $product */
            $product = $orderPosition->getProductId();

            // Produktgröße basierend auf Ausrichtung bestimmen
            $productHeight = $product->getHeight();
            $productWidth = $product->getWidth();

            if ($grid->getProductOrientation() === GridOrientations::Vertical) {
                $productHeight = $product->getWidth();
                $productWidth = $product->getHeight();
            }

            // Y-Position berechnen (logische Position)
            $y = $grid->getStartMarginTop() + (($row - 1) * ($productHeight + $grid->getRowMargin()));

            // Render-Koordinaten basierend auf Origin Point berechnen
            if ($isBottomRight) {
                $renderX = $grid->getWorkSurfaceWidth() - $x - $productWidth;
                $renderY = $grid->getWorkSurfaceHeight() - $y - $productHeight;
            } else {
                $renderX = $x;
                $renderY = $y;
            }

            // Verwende OrderPosition-Elemente, wenn vorhanden, sonst Product-Elemente
            $elementsToRender = $orderPosition->getElements() ?? $product->getElements();

            // Filtere Elemente für die angegebene Seite
            $sideElements = array_filter($elementsToRender, function ($element) use ($side) {
                return ($element['side'] ?? 1) == $side;
            });

            // Im Vorschaumodus: Produktumriss zeichnen
            if ($isPreview) {
                $svg .= $this->svgGenerationService->createOutlineRect(
                    $renderX,
                    $renderY,
                    $productWidth,
                    $productHeight,
                    'black',
                    'none'
                );
            }

            // Elemente rendern
            foreach ($sideElements as $element) {
                // Slots werden nur in der Vorschau gerendert, nicht in der normalen Task-SVG-Generierung
                if ($element['type'] === 'slot' && !$isPreview) {
                    continue;
                }

                // Im Vorschaumodus: Elementumriss zeichnen (aber nicht für Slots)
                if ($isPreview && $element['type'] !== 'slot') {
                    $svg .= $this->svgGenerationService->createOutlineRect(
                        $renderX + $element['border_distance'],
                        $renderY + $element['top'],
                        $element['width'],
                        $element['height'],
                        'green',
                        'none'
                    );
                }
                $svg .= $this->elementRendererRegistry->renderElement(
                    $element,
                    $grid,
                    $product,
                    $orderPosition,
                    $renderX,
                    $renderY,
                    $isPreview
                );
            }

            // Nächste Position berechnen
            $x += $productWidth + $grid->getColumnMargin();

            if (++$column > $grid->getColumnsMax() || $x + $productWidth > $grid->getWorkSurfaceWidth()) {
                $column = 1;
                ++$row;
                $x = $grid->getStartMarginLeft();

                // Prüfen, ob die maximale Anzahl von Zeilen überschritten wurde
                if ($row > $grid->getRowsMax()) {
                    // Schleife beenden, keine weiteren Elemente rendern
                    break;
                }
            }
        }

        // SVG abschließen
        $svg .= $this->svgGenerationService->closeSvg();

        return $svg;
    }

    /**
     * Generiert eine SVG-Vorschau für ein einzelnes Produkt mit den gegebenen Elementen
     * Speziell für die Produktvorschau optimiert
     *
     * @param Product $product Das Produkt
     * @param array $elements Array der Elemente
     * @param int $side Die Seitennummer (1-4)
     * @param bool $isPreview Vorschaumodus aktivieren
     * @param \App\Entity\User|null $user Der User für Bildladen (optional)
     * @return string SVG-Inhalt
     */
    public function generateProductPreviewSvg(Product $product, array $elements, int $side = 1, bool $isPreview = true, ?\App\Entity\User $user = null): string
    {
        // Produktdimensionen verwenden
        $productWidth = $product->getWidth() ?? 100;
        $productHeight = $product->getHeight() ?? 50;

        // SVG-Header erstellen (vereinfacht für Produktvorschau)
        $svg = '<?xml version="1.0" encoding="UTF-8" standalone="no" ?>' . PHP_EOL;
        $svg .= sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%smm" height="%smm" viewBox="0 0 %s %s">%s',
            $productWidth,
            $productHeight,
            $productWidth,
            $productHeight,
            PHP_EOL
        );

        // Produkt-Hintergrund mit Preview-Rahmen zeichnen
        if ($isPreview) {
            $svg .= $this->svgGenerationService->createRect(
                0,
                0,
                $productWidth,
                $productHeight,
                '#004fcb',  // Blauer Rahmen für Preview
                '#e5f0ff'   // Hellblaue Füllung für Preview
            );
        }

        // Elemente für die aktuelle Seite filtern
        $sideElements = array_filter($elements, function($element) use ($side) {
            return ($element['side'] ?? 1) == $side;
        });

        // Erstelle temporäre Objekte für die ElementRenderer
        $tempGrid = new Grid();
        $tempGrid->setProductOrientation(\App\Config\GridOrientations::Horizontal);
        $tempGrid->setWorkSurfaceWidth($productWidth);
        $tempGrid->setWorkSurfaceHeight($productHeight);
        
        // Erstelle temporären Laser mit TRANSFORM-Modus für optimale Browser-Darstellung
        $tempLaser = new \App\Entity\Laser();
        $tempLaser->setSvgMode(\App\Config\SvgMode::TRANSFORM);
        $tempGrid->setLaserId($tempLaser);

        $this->svgGenerationService->setSvgMode(\App\Config\SvgMode::TRANSFORM);

        $tempOrderPosition = new \App\Entity\OrderPosition();
        $tempOrderPosition->setProductId($product);
        
        // Erstelle temporäre Order für OrderPosition mit User-Kontext
        $tempOrder = new \App\Entity\Order();
        if ($user) {
            $tempOrder->setUser($user);
            $tempOrderPosition->setUserId($user);
        }
        $tempOrderPosition->setOrderId($tempOrder);

        // Elemente rendern
        foreach ($sideElements as $element) {

            // Arbeitsbereich zeichnen
            $borderColor = match ($element['type'] ?? 'text') {
                'text_with_image' => 'rgb(251 191 36)', // Amber-400
                'image' => 'rgb(232 121 249)', // Fuchsia-400
                'text' => 'rgb(52 211 153)', // Emerald-400
                'slot' => 'rgb(59 130 246)', // Blue-500
                default => 'rgb(52 211 153)' // Fallback auf text-Farbe
            };

            $fillColor = match ($element['type'] ?? 'text') {
                'text_with_image' => 'rgba(255, 251, 235,.3)', // Amber-50
                'image' => 'rgba(253, 244, 255,.3)', // Fuchsia-50
                'text' => 'rgba(236, 253, 245,.3)', // Emerald-50
                'slot' => 'rgba(239, 246, 255,.3)', // Blue-50
                default => 'rgba(236, 253, 245,.3)' // Fallback auf text-Farbe
            };

            // Im Vorschaumodus: Elementumriss zeichnen (aber nicht für Slots)
            if ($isPreview && $element['type'] !== 'slot' && isset($element['width'], $element['height'], $element['border_distance'], $element['top'])) {
                $svg .= $this->svgGenerationService->createOutlineRect(
                    $element['border_distance'] ?? 0,
                    $element['top'] ?? 0,
                    $element['width'] ?? 10,
                    $element['height'] ?? 10,
                    $borderColor,
                    $fillColor

                );
            }
            
            $svg .= $this->elementRendererRegistry->renderElement(
                $element,
                $tempGrid,
                $product,
                $tempOrderPosition,
                0, // x - Produkt startet bei 0
                0, // y - Produkt startet bei 0
                $isPreview
            );
        }

        // SVG abschließen
        $svg .= $this->svgGenerationService->closeSvg();

        return $svg;
    }

    /**
     * Generiert alle SVG-Dateien für einen Task (eine pro Seite)
     *
     * @param Task $task Der Task
     * @param bool $isPreview Vorschaumodus aktivieren
     * @return array Array mit SVG-Inhalten, indiziert nach Seitennummer
     */
    public function generateAllTaskSvgs(Task $task, bool $isPreview = false): array
    {
        $result = [];
        $maxSides = $this->getMaxSides($task);

        for ($side = 1; $side <= $maxSides; $side++) {
            $result[$side] = $this->generateTaskSvg($task, $side, $isPreview);
        }

        return $result;
    }

    /**
     * Ermittelt die maximale Anzahl der Seiten für einen Task
     */
    public function getMaxSides(Task $task): int
    {
        $maxSides = 1;

        foreach ($task->getOrderPositions() as $orderPosition) {
            $product = $orderPosition->getProductId();
            if ($product && $product->getSides() > $maxSides) {
                $maxSides = $product->getSides();
            }

            // Auch Elemente prüfen
            $elements = $orderPosition->getElements() ?? [];
            foreach ($elements as $element) {
                if (isset($element['side']) && $element['side'] > $maxSides) {
                    $maxSides = $element['side'];
                }
            }
        }

        return $maxSides;
    }

    /**
     * Generiert ein JIG-SVG für ein Grid und ein Produkt
     */
    public function generateJigSvg(
        Grid $grid,
        Product $product,
        float $offsetX,
        float $offsetY,
        string $jigColor,
        string $numberingColor,
        float $fontSize
    ): string {
        // User aus Grid holen
        $user = $grid->getUserId();
        $colorMap = $this->colorService->getColorMap($user);
        
        // SVG-Header erstellen
        $svg = $this->svgGenerationService->createSvgHeader($grid);

        // Arbeitsbereich zeichnen (nicht für Plotter)
        $laser = $grid->getLaserId();

        // Origin Point bestimmen (Standard: TOP_LEFT)
        $isBottomRight = ($laser !== null && $laser->getOriginPoint() === OriginPoint::BOTTOM_RIGHT);

        $svg .= $this->svgGenerationService->createRect(
            0,
            0,
            $grid->getWorkSurfaceWidth(),
            $grid->getWorkSurfaceHeight(),
            'green'
        );

        // Grid-Name hinzufügen mit mehr Abstand vom Rand
        $svg .= $this->svgGenerationService->createText(
            $fontSize * 1.5, // x-Position - etwas mehr Abstand für die Rotation
            $fontSize * 1.5, // y-Position - etwas mehr Abstand für die Rotation
            $grid->getName(),
            'Go Noto Kurrent-Regular',
            $fontSize,
            $colorMap[$numberingColor] ?? 'black',
            'start',
            sprintf('rotate(90, %1$s, %1$s)', $fontSize * 1.5) // Rotation um den angepassten Startpunkt
        );

        $row = 1;
        $column = 1;
        $x = $grid->getStartMarginLeft();
        $y = $grid->getStartMarginTop() + $offsetY / 2;
        $positionNumber = 1;

        for ($i = 0; $i < $grid->getColumnsMax() * $grid->getRowsMax(); $i++) {
            $productHeight = $product->getHeight();
            $productWidth = $product->getWidth();

            if ($grid->getProductOrientation() === GridOrientations::Vertical) {
                $productHeight = $product->getWidth();
                $productWidth = $product->getHeight();
            }

            if ($offsetX) {
                if ($column === 1) {
                    $x += $offsetX / 2;
                } else {
                    $x += $offsetX;
                }
                $productWidth -= $offsetX;
            }

            if ($offsetY) {
                $productHeight -= $offsetY;
            }

            // Prüfe ob das Produkt Slot-Elemente hat
            $productElements = $product->getElements();
            $hasSlots = false;
            foreach ($productElements as $element) {
                if ($element['type'] === 'slot') {
                    $hasSlots = true;
                    break;
                }
            }

            // Render-Koordinaten basierend auf Origin Point berechnen
            if ($isBottomRight) {
                $renderX = $grid->getWorkSurfaceWidth() - $x - $productWidth;
                $renderY = $grid->getWorkSurfaceHeight() - $y - $productHeight;
            } else {
                $renderX = $x;
                $renderY = $y;
            }

            // Produktumriss nur zeichnen, wenn keine Slots vorhanden sind
            if (!$hasSlots) {
                $svg .= $this->svgGenerationService->createRect(
                    $renderX,
                    $renderY,
                    $productWidth,
                    $productHeight,
                    $colorMap[$jigColor] ?? 'black',
                    'none'
                );
            }

            // Slot-Elemente des Produkts rendern (für alle Seiten)
            foreach ($productElements as $element) {
                if ($element['type'] === 'slot') {
                    // Slot-Position relativ zum Produkt berechnen
                    $slotX = $renderX + (float)($element['border_distance'] ?? 0);
                    $slotY = $renderY + (float)($element['top'] ?? 0);
                    $slotWidth = (float)($element['width'] ?? 10);
                    $slotHeight = (float)($element['height'] ?? 10);

                    // Verwende die Jig-Color für Slots (nicht die Element-Color)
                    $slotColor = $colorMap[$jigColor] ?? 'black';

                    // Slot als Rechteck zeichnen
                    $svg .= $this->svgGenerationService->createRect(
                        $slotX,
                        $slotY,
                        $slotWidth,
                        $slotHeight,
                        $slotColor,
                        'none'
                    );

                    // Slot-Namen oberhalb des Slots hinzufügen (in Positionsnummern-Farbe)
                    // Für Slots wird der Name im 'slot_name' Feld gespeichert, nicht im 'text' Feld
                    $slotName = $element['slot_name'] ?? $element['text'] ?? 'Slot';
                    if (!empty($slotName) && $slotName !== 'Slot') {
                        $slotNameX = $slotX + ($slotWidth / 2); // Horizontal zentriert über dem Slot
                        $slotNameY = $slotY - ($fontSize * 0.2); // Oberhalb des Slots mit Abstand

                        $svg .= $this->svgGenerationService->createText(
                            $slotNameX,
                            $slotNameY,
                            $slotName,
                            'Go Noto Kurrent-Regular',
                            $fontSize * 0.8, // Etwas kleinere Schrift als Positionsnummern
                            $colorMap[$numberingColor] ?? 'black',
                            'middle' // Zentrierte Ausrichtung
                        );
                    }
                }
            }

            // Positionsnummer hinzufügen - oberhalb des Produkts
            $numberX = $renderX + ($productWidth / 2);  // Horizontal zentriert
            $numberY = $renderY + ($fontSize * 0.05); // Auf dem oberen Rahmen, mit Abstand von fontSize
            //$fontSize = min(8, $productWidth * 0.10); // Schriftgröße angepasst an Produktgröße, max 8mm

            $svg .= $this->svgGenerationService->createText(
                $numberX,
                $numberY,
                (string)$positionNumber,
                'Go Noto Kurrent-Regular',
                $fontSize,
                $colorMap[$numberingColor] ?? 'black',
                'middle' // Zentrierte Ausrichtung
            );

            $positionNumber++; // Zähler erhöhen

            // Nächste Position berechnen
            $x += $productWidth + $grid->getColumnMargin();
            if (++$column > $grid->getColumnsMax() || $x + $productWidth > $grid->getWorkSurfaceWidth()) {
                $column = 1;
                ++$row;
                if ($grid->getRowsMax() < $row) {
                    break;
                }
                $x = $grid->getStartMarginLeft();
                $y += $productHeight + $grid->getRowMargin();
                if ($offsetY) {
                    $y += $offsetY;
                }
            }
        }

        // SVG abschließen
        $svg .= $this->svgGenerationService->closeSvg();

        return $svg;
    }

    /**
     * Generiert ein Laufzettel-SVG für einen Task mit Informationen zu allen Seiten
     */
    public function generateDocketSvg(Task $task): string
    {
        $grid = $task->getGridId();
        if ($grid === null) {
            throw new RuntimeException('Task hat kein Grid zugewiesen');
        }

        // User aus Grid holen
        $user = $grid->getUserId();
        $colorMap = $this->colorService->getColorMap($user);

        $orderPositions = $task->getOrderPositions();

        // SVG-Header erstellen
        $svg = $this->svgGenerationService->createSvgHeader($grid);

        // Arbeitsbereich zeichnen
        $svg .= $this->svgGenerationService->createRect(
            0,
            0,
            $grid->getWorkSurfaceWidth(),
            $grid->getWorkSurfaceHeight(),
            'green'
        );

        $row = 1;
        $column = 1;
        $x = $grid->getStartMarginLeft();
        $i = 1;

        foreach ($orderPositions as $orderPosition) {
            $order = $orderPosition->getOrderId();
            if ($order === null) {
                continue;
            }

            /** @var Product $product */
            $product = $orderPosition->getProductId();
            $productHeight = $product->getHeight();
            $productWidth = $product->getWidth();

            if ($grid->getProductOrientation() === GridOrientations::Vertical) {
                $productHeight = $product->getWidth();
                $productWidth = $product->getHeight();
            }

            $y = $grid->getStartMarginTop() + (($row - 1) * ($productHeight + $grid->getRowMargin()));

            // Berechne Position für Text
            $isVertical = $grid->getProductOrientation() === GridOrientations::Vertical;

            if ($isVertical) {
                $textX = $x + 10; // 10mm Randabstand für Laufzetteltext
                $textY = $y;
                $transformAttr = sprintf('rotate(90, %s, %s)', $textX, $textY);
            } else {
                $textX = $x + 10; // 10mm Randabstand für Laufzetteltext
                $textY = $y + $productHeight / 2 + (12 / 3); // Vertikal zentrieren + leichte Anpassung für Textbasislinie
                $transformAttr = null;
            }

            // Anzahl der Seiten anzeigen
            $sides = $product ? $product->getSides() : 1;
            $text = sprintf('%s %s (%d Seiten)', $i++, $order->getOrderId(), $sides);

            // Text-Element erstellen
            $svg .= $this->svgGenerationService->createText(
                $textX,
                $textY,
                $text,
                'Go Noto Kurrent-Regular',
                12,
                $colorMap['00'] ?? '#000000',
                'start',
                $transformAttr
            );

            // Nächste Position berechnen
            $x += $productWidth + $grid->getColumnMargin();

            if (++$column > $grid->getColumnsMax() || $x + $productWidth > $grid->getWorkSurfaceWidth()) {
                $column = 1;
                ++$row;
                $x = $grid->getStartMarginLeft();

                // Prüfen, ob die maximale Anzahl von Zeilen überschritten wurde
                if ($row > $grid->getRowsMax()) {
                    // Schleife beenden, keine weiteren Elemente rendern
                    break;
                }
            }
        }

        // SVG abschließen
        $svg .= $this->svgGenerationService->closeSvg();

        return $svg;
    }

    /**
     * Generiert den PDF-Inhalt für einen Laufzettel mit Informationen zu allen Seiten
     */
    public function generateDocketPdf(Task $task): string
    {
        // Ermittele den User aus dem Task-Kontext (z. B. erste OrderPosition)
        $user = $this->resolveUserFromTask($task);

        // Nutzerpräferenzen lesen (Fallbacks auf A4/Portrait)
        [$orientation, $pageFormat] = $this->resolveUserPdfPreferences($user);

        // Vorher: $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf = new TCPDF($orientation, 'mm', $pageFormat, true, 'UTF-8', false);

        $pdf->SetCreator('SHOP2LASER');
        $pdf->SetAuthor('SHOP2LASER');
        $pdf->SetTitle($this->translator->trans('task.docket.title', [], 'task'));

        // Go Noto Kurrent als benutzerdefinierte Schriftart hinzufügen - nur einmal
        $fontPath = $this->parameterBag->get('kernel.project_dir') . '/assets/fonts/Go Noto Kurrent-Regular.ttf';

        $fontName = null;

        if (file_exists($fontPath)) {
            $fontName = TCPDF_FONTS::addTTFfont($fontPath, '', '', 96);
        }

        if ($fontName === null) {
            throw new RuntimeException('Font not found');
        }

        $regularFont = $fontName;

        $pdf->SetFont($regularFont, '', 12, '', false);
        $pdf->AddPage();

        // Header mit Bold-Schriftart
        $pdf->SetFont($regularFont, 'B', 14, '', false);
        $taskNumber = $task->getTaskNumber() ? '#' . $task->getTaskNumber() . ' ' : '';
        $pdf->Cell(0, 10, sprintf('%s%s', $taskNumber,
            sprintf($this->translator->trans('task.docket.date_from', [], 'task'), $task->getCtime()->format('d.m.Y'))),
            0, 1, 'C');
        $pdf->Ln(10);
        $pdf->SetFont($regularFont, '', 10, '', false);

        $i = 1;
        foreach ($task->getOrderPositions() as $orderPosition) {
            $order = $orderPosition->getOrderId();
            if ($order === null) {
                continue;
            }

            // Speichere aktuelle Position und beginne Transaktion
            $startY = $pdf->GetY();
            $pdf->startTransaction();
            $pageBefore = $pdf->getPage();

            // Temporäre Ausgabe, um Höhe zu messen
            $pdf->SetFont($regularFont, 'B', 11, '', false);
            $externalRefText = '';
            if ($order->getOrderId()) {
                $channelName = $order->getChannelName() ?: $order->getChannel();
                $externalRefText = sprintf(' | %s (%s)', $order->getOrderId(), $channelName);
            }
            $headerText = sprintf('%d. %s | %s %s', $i, $externalRefText, $order->getFirstname(),
                $order->getLastname());
            $pdf->Cell(0, 6, $headerText, 0, 1);

            $pdf->SetFont($regularFont, '', 10, '', false);
            $product = $orderPosition->getProductId();
            $sides = $product ? $product->getSides() : 1;
            $pdf->Cell(10, 5, '', 0, 0);
            $pdf->Cell(0, 5,
                sprintf($this->translator->trans('task.docket.product_label', [], 'task'), $product->getName(), $sides),
                0, 1);

            $elements = $orderPosition->getElements() ?? [];
            $elementsBySide = [];
            foreach ($elements as $element) {
                $side = $element['side'] ?? 1;
                $elementsBySide[$side][] = $element;
            }

            for ($side = 1; $side <= $sides; $side++) {
                $pdf->Cell(15, 5, '', 0, 0);
                $sideElements = $elementsBySide[$side] ?? [];

                $textWithImageElement = null;
                foreach ($sideElements as $element) {
                    if ($element['type'] === 'text_with_image') {
                        $textWithImageElement = $element;
                        break;
                    }
                }

                if ($textWithImageElement) {
                    $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.side_with_text', [], 'task'), $side,
                        $textWithImageElement['text'] ?? ''), 0, 1);
                } else {
                    $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.side_label', [], 'task'), $side), 0,
                        1);
                }

                if (empty($sideElements)) {
                    $pdf->Cell(25, 5, '', 0, 0);
                    $pdf->Cell(0, 5, $this->translator->trans('task.docket.no_elements', [], 'task'), 0, 1);
                    continue;
                }

                foreach ($sideElements as $element) {
                    if ($element['type'] === 'text_with_image') {
                        continue;
                    }

                    $pdf->Cell(25, 5, '', 0, 0);

                    if ($element['type'] === 'text') {
                        $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.text_element', [], 'task'),
                            $element['text'] ?? '',
                            $element['font'] ?? $this->translator->trans('task.docket.font_default', [], 'task'),
                            $element['color'] ?? $this->translator->trans('task.docket.color_default', [], 'task')
                        ), 0, 1);
                    } elseif ($element['type'] === 'image') {
                        $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.image_element', [], 'task'),
                            $element['text'] ?? '',
                            $element['color'] ?? $this->translator->trans('task.docket.color_default', [], 'task')
                        ), 0, 1);
                    }
                }
            }

            $pdf->Ln(2);

            // Prüfen, ob neue Seite entstanden ist
            if ($pdf->getPage() > $pageBefore || $pdf->GetY() > 275) {
                // Rollback und neue Seite erzeugen
                $pdf->rollbackTransaction(true);
                $pdf->AddPage();
            } else {
                // Rollback, dann echte Ausgabe auf gleicher Seite
                $pdf->rollbackTransaction(true);
            }

            // Jetzt echte Ausgabe
            $pdf->SetFont($regularFont, 'B', 11, '', false);
            $pdf->Cell(0, 6, $headerText, 0, 1);
            $pdf->SetFont($regularFont, '', 10, '', false);
            $pdf->Cell(10, 5, '', 0, 0);
            $pdf->Cell(0, 5,
                sprintf($this->translator->trans('task.docket.product_label', [], 'task'), $product->getName(), $sides),
                0, 1);

            for ($side = 1; $side <= $sides; $side++) {
                $pdf->Cell(15, 5, '', 0, 0);
                $sideElements = $elementsBySide[$side] ?? [];

                $textWithImageElement = null;
                foreach ($sideElements as $element) {
                    if ($element['type'] === 'text_with_image') {
                        $textWithImageElement = $element;
                        break;
                    }
                }

                if ($textWithImageElement) {
                    $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.side_with_text', [], 'task'), $side,
                        $textWithImageElement['text'] ?? ''), 0, 1);
                } else {
                    $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.side_label', [], 'task'), $side), 0,
                        1);
                }

                if (empty($sideElements)) {
                    $pdf->Cell(25, 5, '', 0, 0);
                    $pdf->Cell(0, 5, $this->translator->trans('task.docket.no_elements', [], 'task'), 0, 1);
                    continue;
                }

                foreach ($sideElements as $element) {
                    if ($element['type'] === 'text_with_image') {
                        continue;
                    }

                    $pdf->Cell(25, 5, '', 0, 0);

                    if ($element['type'] === 'text') {
                        $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.text_element', [], 'task'),
                            $element['text'] ?? '',
                            $element['font'] ?? $this->translator->trans('task.docket.font_default', [], 'task'),
                            $element['color'] ?? $this->translator->trans('task.docket.color_default', [], 'task')
                        ), 0, 1);
                    } elseif ($element['type'] === 'image') {
                        $pdf->Cell(0, 5, sprintf($this->translator->trans('task.docket.image_element', [], 'task'),
                            $element['text'] ?? '',
                            $element['color'] ?? $this->translator->trans('task.docket.color_default', [], 'task')
                        ), 0, 1);
                    }
                }
            }

            $pdf->Ln(2);

            // Trennlinie nach jeder Bestellung
            $margins = $pdf->getMargins();
            $left = $margins['left'];
            $right = $margins['right'];
            $y = $pdf->GetY();
            $pageWidth = $pdf->getPageWidth();

            // Optional: Seitenrand prüfen, damit die Linie nicht auf neue Seite rutscht
            if ($y > ($pdf->getPageHeight() - $margins['bottom'] - 5)) {
                $pdf->AddPage();
                $y = $pdf->GetY();
            }

            // Zeichnen (dezentes Grau)
            $pdf->SetDrawColor(60, 60, 60);
            $pdf->SetLineWidth(0.2);
            $pdf->Line($left, $y, $pageWidth - $right, $y);
            $pdf->Ln(3);

            $i++;
        }

        return $pdf->Output('', 'S');
    }

    /**
     * Ermittelt den User aus dem Task-Kontext.
     * Nimmt die erste OrderPosition und deren Order->User.
     */
    private function resolveUserFromTask(Task $task): ?\App\Entity\User
    {
        foreach ($task->getOrderPositions() as $position) {
            $order = $position->getOrderId();
            if ($order && $order->getUser()) {
                return $order->getUser();
            }
        }
        return null;
    }

    /**
     * Liest Orientation/Format aus User-Settings, inkl. Fallbacks.
     * Unterstützt Standardformate von TCPDF. Optional: Customgröße (mm) als [w, h] möglich.
     */
    private function resolveUserPdfPreferences(?\App\Entity\User $user): array
    {
        // Defaults
        $defaultOrientation = 'P'; // Portrait
        $defaultFormat = 'A4';

        // Lies Einstellungen aus dem User (Property-Namen bitte anpassen)
        $preferredSize = null;
        $preferredOrientation = null;

        if ($user) {
            // Papierformat und Orientierung aus User-Einstellungen laden
            $preferredSize = $user->getPreferredPaperSize() ?: null;
            $preferredOrientation = $user->getPreferredPaperOrientation() ?: null;
        }

        $orientation = in_array($preferredOrientation, ['P', 'L'], true)
            ? $preferredOrientation
            : $defaultOrientation;

        // Erlaubte benannte Formate laut TCPDF
        $allowedNamed = [
            'A3','A4','A5','A6',
            'Letter','Legal','Ledger','Tabloid','Executive','Folio'
        ];

        // 1) Benanntes Format
        if (is_string($preferredSize) && in_array($preferredSize, $allowedNamed, true)) {
            return [$orientation, $preferredSize];
        }

        // 2) Optional: Benutzerdefinierte Größe, z. B. als "CUSTOM:210x297"
        // Wenn du so etwas speichern möchtest, kannst du es hier parsen:
        // Muster: "CUSTOM:<breite>x<hoehe>" in mm
        if (is_string($preferredSize) && str_starts_with($preferredSize, 'CUSTOM:')) {
            $dim = substr($preferredSize, 7);
            if (preg_match('/^([0-9]+(?:\\.[0-9]+)?)x([0-9]+(?:\\.[0-9]+)?)$/', $dim, $m)) {
                $w = (float)$m[1];
                $h = (float)$m[2];
                if ($w > 0 && $h > 0) {
                    // TCPDF akzeptiert array(width, height) in mm
                    return [$orientation, [$w, $h]];
                }
            }
        }

        // Fallback
        return [$orientation, $defaultFormat];
    }

}
