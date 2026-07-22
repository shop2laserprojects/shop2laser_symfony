<?php

namespace App\Service;

use DOMDocument;
use DOMElement;
use Exception;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

class SvgSanitizerService
{
    private LoggerInterface $logger;
    private SvgoOptimizerService $svgoOptimizer;

    // Erlaubte SVG-Elemente (Whitelist-Ansatz)
    private const ALLOWED_ELEMENTS = [
        'svg',
        'g',
        'path',
        'rect',
        'circle',
        'ellipse',
        'line',
        'polyline',
        'polygon',
        'text',
        'tspan',
        'textPath',
        'defs',
        'use',
        'symbol',
        'marker',
        'clipPath',
        'mask',
        'pattern',
        'linearGradient',
        'radialGradient',
        'stop',
        'title',
        'desc',
        'style' // Style-Tags für SVG-Styling erlauben
    ];

    // Explizit verbotene Elemente (werden immer entfernt)
    private const FORBIDDEN_ELEMENTS = [
        'script',
        // 'style', // Style-Tags sind für SVG-Styling erlaubt
        'object',
        'embed',
        'iframe',
        'frame',
        'frameset',
        'applet',
        'base',
        'link',
        'meta',
        'form',
        'input',
        'button',
        'textarea',
        'select',
        'option',
        'audio',
        'video',
        'source',
        'track'
    ];

    // Erlaubte Attribute (Whitelist-Ansatz)
    private const ALLOWED_ATTRIBUTES = [
        'id',
        'class',
        'x',
        'y',
        'x1',
        'y1',
        'x2',
        'y2',
        'cx',
        'cy',
        'r',
        'rx',
        'ry',
        'width',
        'height',
        'viewBox',
        'viewbox',
        'preserveAspectRatio',
        'transform',
        'style',
        'd',
        'points',
        'fill',
        'stroke',
        'stroke-width',
        'stroke-linecap',
        'stroke-linejoin',
        'stroke-dasharray',
        'stroke-dashoffset',
        'opacity',
        'fill-opacity',
        'stroke-opacity',
        'font-family',
        'font-size',
        'font-weight',
        'font-style',
        'text-anchor',
        'dominant-baseline',
        'alignment-baseline',
        'baseline-shift',
        'letter-spacing',
        'word-spacing',
        'text-decoration',
        'xmlns',
        'xmlns:xlink',
        'version',
        'gradientUnits',
        'gradientTransform',
        'spreadMethod',
        'offset',
        'stop-color',
        'stop-opacity',
        'patternUnits',
        'patternTransform',
        'clipPathUnits',
        'maskUnits',
        'maskContentUnits',
        'markerUnits',
        'markerWidth',
        'markerHeight',
        'orient',
        'refX',
        'refY',
        'href',
        'xlink:href',
        // Wichtige SVG-Rendering-Attribute
        'fill-rule',
        'clip-rule',
        'fill-opacity',
        'stroke-miterlimit',
        'stroke-dasharray',
        'stroke-dashoffset',
        'marker-start',
        'marker-mid',
        'marker-end',
        'clip-path',
        'mask',
        'filter',
        'color',
        'color-interpolation',
        'color-rendering',
        'shape-rendering',
        'text-rendering',
        'image-rendering',
        'vector-effect',
        // CSS-Styling Attribute
        'type', // für <style type="text/css">
        'media', // für Media Queries in <style>
        'title' // für <style title="...">
    ];

    // Gefährliche Attribute, die entfernt werden müssen
    private const DANGEROUS_ATTRIBUTES = [
        'onload',
        'onclick',
        'onmouseover',
        'onmouseout',
        'onmousemove',
        'onmousedown',
        'onmouseup',
        'onfocus',
        'onblur',
        'onkeydown',
        'onkeyup',
        'onkeypress',
        'onsubmit',
        'onreset',
        'onselect',
        'onchange',
        'onerror',
        'onabort',
        'onresize',
        'onscroll',
        'onunload',
        'onbeforeunload'
    ];

    public function __construct(LoggerInterface $logger, SvgoOptimizerService $svgoOptimizer)
    {
        $this->logger = $logger;
        $this->svgoOptimizer = $svgoOptimizer;
    }

    /**
     * Sanitized SVG-Code und entfernt gefährliche Inhalte
     * Optimiert den SVG-Code zuerst mit SVGO, dann Sanitization
     *
     * @param string $svgCode Der zu bereinigende SVG-Code
     * @param bool $optimize Ob SVGO-Optimierung angewendet werden soll (Standard: true)
     * @return string Der bereinigte und optimierte SVG-Code
     * @throws InvalidArgumentException Wenn der SVG-Code ungültig ist
     */
    public function sanitize(string $svgCode, bool $optimize = true): string
    {
        if (empty($svgCode)) {
            throw new InvalidArgumentException('SVG code cannot be empty');
        }

        // Größenbeschränkung (max 1MB)
        if (strlen($svgCode) > 1024 * 1024) {
            throw new InvalidArgumentException('SVG code is too large (max 1MB)');
        }

        try {
            // SCHRITT 1: SVGO-Optimierung (falls aktiviert)
            $processedSvg = $svgCode;
            if ($optimize) {
                try {
                    $processedSvg = $this->svgoOptimizer->optimize($svgCode);
                    $this->logger->debug('SVG optimized with SVGO before sanitization', [
                        'original_size' => strlen($svgCode),
                        'optimized_size' => strlen($processedSvg)
                    ]);
                } catch (Exception $e) {
                    $this->logger->warning('SVGO optimization failed, proceeding with original SVG', [
                        'error' => $e->getMessage()
                    ]);
                    // Bei SVGO-Fehlern: Mit originalem SVG-Code fortfahren
                    $processedSvg = $svgCode;
                }
            }

            // SCHRITT 2: Sicherheits-Sanitization
            // Erstelle DOMDocument für sichere XML-Verarbeitung
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->formatOutput = false;
            $dom->preserveWhiteSpace = true;

            // Lade optimierten SVG-Code als XML
            $previousUseInternalErrors = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($processedSvg, LIBXML_NOENT | LIBXML_NONET);
            $errors = libxml_get_errors();
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseInternalErrors);

            if (!$loaded || !empty($errors)) {
                $errorMessages = array_map(fn($error) => trim($error->message), $errors);
                throw new InvalidArgumentException('Invalid XML/SVG: ' . implode(', ', $errorMessages));
            }

            // Prüfe, ob Root-Element ein SVG ist
            if ($dom->documentElement->nodeName !== 'svg') {
                throw new InvalidArgumentException('Root element must be <svg>');
            }

            // Entferne gefährliche Elemente und Attribute
            $this->sanitizeElement($dom->documentElement);

            // Gebe bereinigten SVG-Code zurück
            $sanitizedSvg = $dom->saveXML($dom->documentElement);

            $this->logger->info('SVG successfully sanitized', [
                'original_length' => strlen($svgCode),
                'sanitized_length' => strlen($sanitizedSvg)
            ]);

            return $sanitizedSvg;

        } catch (Exception $e) {
            $this->logger->error('SVG sanitization failed', [
                'error' => $e->getMessage(),
                'svg_preview' => substr($svgCode, 0, 200) . '...'
            ]);
            throw new InvalidArgumentException('SVG sanitization failed: ' . $e->getMessage());
        }
    }

    /**
     * Bereinigt ein DOM-Element rekursiv
     */
    private function sanitizeElement(DOMElement $element): void
    {
        // Prüfe explizit verbotene Elemente zuerst
        if (in_array($element->nodeName, self::FORBIDDEN_ELEMENTS, true)) {
            $this->logger->warning('Removing forbidden SVG element', ['element' => $element->nodeName]);
            $element->parentNode->removeChild($element);
            return;
        }

        // Prüfe, ob Element erlaubt ist
        if (!in_array($element->nodeName, self::ALLOWED_ELEMENTS, true)) {
            $this->logger->warning('Removing disallowed SVG element', ['element' => $element->nodeName]);
            $element->parentNode->removeChild($element);
            return;
        }

        // Entferne gefährliche Attribute
        $attributesToRemove = [];
        foreach ($element->attributes as $attribute) {
            $attrName = strtolower($attribute->name);

            // Entferne explizit gefährliche Attribute
            if (in_array($attrName, self::DANGEROUS_ATTRIBUTES, true)) {
                $attributesToRemove[] = $attribute->name;
                continue;
            }

            // Entferne nicht erlaubte Attribute
            if (!in_array($attrName, self::ALLOWED_ATTRIBUTES, true)) {
                $attributesToRemove[] = $attribute->name;
                continue;
            }

            // Prüfe Attributwerte auf gefährliche Inhalte
            $attrValue = $attribute->value;
            if ($this->containsDangerousContent($attrValue)) {
                $attributesToRemove[] = $attribute->name;
                continue;
            }

            // Spezielle Prüfung für href/xlink:href Attribute
            if (in_array($attrName, ['href', 'xlink:href'], true)) {
                if (!$this->isAllowedHref($attrValue)) {
                    $attributesToRemove[] = $attribute->name;
                }
            }
        }

        // Entferne markierte Attribute
        foreach ($attributesToRemove as $attrName) {
            $element->removeAttribute($attrName);
            $this->logger->debug('Removed dangerous attribute', [
                'element' => $element->nodeName,
                'attribute' => $attrName
            ]);
        }

        // Bereinige Kind-Elemente rekursiv
        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $children[] = $child;
            }
        }

        foreach ($children as $child) {
            $this->sanitizeElement($child);
        }
    }

    /**
     * Prüft, ob ein Attributwert gefährliche Inhalte enthält
     */
    private function containsDangerousContent(string $value): bool
    {
        $value = strtolower($value);

        // Prüfe auf JavaScript
        if (strpos($value, 'javascript:') !== false) {
            return true;
        }

        // Prüfe auf Data-URLs mit JavaScript
        if (strpos($value, 'data:') !== false && strpos($value, 'javascript') !== false) {
            return true;
        }

        // Prüfe auf Script-Tags in Style-Attributen
        if (strpos($value, '<script') !== false || strpos($value, '</script') !== false) {
            return true;
        }

        // Prüfe auf Expression() in CSS (IE-spezifisch)
        if (strpos($value, 'expression(') !== false) {
            return true;
        }

        return false;
    }

    /**
     * Prüft, ob ein href-Wert erlaubt ist
     */
    private function isAllowedHref(string $href): bool
    {
        $href = trim($href);

        // Leere hrefs sind erlaubt
        if (empty($href)) {
            return true;
        }

        // Fragment-Referenzen (#id) sind erlaubt
        if (str_starts_with($href, '#')) {
            return true;
        }

        // Relative Pfade ohne Protokoll sind nicht erlaubt (Sicherheit)
        if (!str_contains($href, ':')) {
            return false;
        }

        // Nur bestimmte Protokolle erlauben
        $allowedProtocols = ['http:', 'https:', 'data:'];
        foreach ($allowedProtocols as $protocol) {
            if (str_starts_with($href, $protocol)) {
                // Zusätzliche Prüfung für data: URLs
                if ($protocol === 'data:' && $this->containsDangerousContent($href)) {
                    return false;
                }
                return true;
            }
        }

        return false;
    }

    /**
     * Validiert SVG-Code ohne Sanitization (nur Syntax-Prüfung)
     */
    public function validate(string $svgCode): bool
    {
        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $previousUseInternalErrors = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($svgCode, LIBXML_NOENT | LIBXML_NONET);
            $errors = libxml_get_errors();
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseInternalErrors);

            return $loaded && empty($errors) && $dom->documentElement->nodeName === 'svg';
        } catch (Exception $e) {
            return false;
        }
    }
}
