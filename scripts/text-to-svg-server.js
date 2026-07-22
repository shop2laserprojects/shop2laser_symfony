#!/usr/bin/env node

const express = require('express');
const TextToSVG = require('text-to-svg');
const fs = require('fs');
const path = require('path');
const https = require('https');
const http = require('http');
const opentype = require('opentype.js');
const {DOMParser, XMLSerializer} = require('@xmldom/xmldom');
const { unionSvgPaths } = require('./utils/unionSvgPaths'); // NEU

const app = express();
const PORT = process.env.PORT || 3000;

process.setMaxListeners(20);

const MEMORY_LIMIT = 512 * 1024 * 1024; // 512MB
const checkMemory = () => {
    const usage = process.memoryUsage();
    if (usage.heapUsed > MEMORY_LIMIT) {
        console.error('Memory limit exceeded');
        process.exit(1);
    }
};

const fontCache = new Map();
const MAX_FONT_CACHE_SIZE = 50;

// Cache für opentype.js Fonts (by URL)
const opentypeFontCache = new Map();

app.use(express.json({limit: '5mb'}));

// Hilfsfunktion: robusten Font-Pfad ermitteln
function resolveFontPath(incomingPath) {
    // 1) Originalpfad
    if (incomingPath && fs.existsSync(incomingPath)) {
        return incomingPath;
    }

    // 2) Fallback: unter ./assets/fonts anhand des Dateinamens versuchen
    const base = path.basename(incomingPath || '');
    if (base) {
        const candidate = path.join(process.cwd(), 'assets', 'fonts', base);
        if (fs.existsSync(candidate)) {
            console.warn('[text-to-svg] Incoming fontPath not found, using fallback:', candidate);
            return candidate;
        }
    }

    return null;
}

// ─── opentype.js Hilfsfunktionen für Amazon SVG Konvertierung ────────────────

const toArray = (nodeList) => Array.from(nodeList || []);

/**
 * Parst alle @font-face Regeln aus dem SVG-String und gibt eine Map
 * font-family → URL zurück.
 */
function parseFontFacesFromSvg(svgString) {
    const map = new Map();
    const matches = [...svgString.matchAll(/@font-face\s*\{([\s\S]*?)\}/g)];
    for (const m of matches) {
        const block = m[1];
        const fam = block.match(/font-family:\s*['"]([^'"]+)['"]/);
        const url = block.match(/src:\s*url\(\s*['"]([^'"]+)['"]\s*\)/);
        if (fam && url) map.set(fam[1], url[1]);
    }
    return map;
}

/**
 * Lädt einen Font von einer URL und gibt ein opentype.Font-Objekt zurück.
 * Ergebnis wird gecacht (pro URL).
 */
function loadOpentypeFontFromUrl(url) {
    if (opentypeFontCache.has(url)) {
        return Promise.resolve(opentypeFontCache.get(url));
    }

    return new Promise((resolve, reject) => {
        const client = url.startsWith('https:') ? https : http;
        const request = client.get(url, {
            timeout: 15000,
            headers: {'User-Agent': 'Mozilla/5.0 (compatible; shop2laser/1.0)'}
        }, (response) => {
            if (response.statusCode !== 200) {
                return reject(new Error(`Font download failed: HTTP ${response.statusCode}`));
            }
            const chunks = [];
            response.on('data', chunk => chunks.push(chunk));
            response.on('end', () => {
                const buffer = Buffer.concat(chunks);
                // Node Buffer → ArrayBuffer (wie opentype.parse erwartet)
                const ab = buffer.buffer.slice(
                    buffer.byteOffset,
                    buffer.byteOffset + buffer.byteLength
                );
                try {
                    const font = opentype.parse(ab);
                    opentypeFontCache.set(url, font);
                    console.log('[convert-amazon-svg] Font cached:', url.substring(0, 80) + '...');
                    resolve(font);
                } catch (e) {
                    reject(new Error(`Failed to parse font: ${e.message}`));
                }
            });
            response.on('error', reject);
        });
        request.on('timeout', () => {
            request.destroy();
            reject(new Error('Font download timeout'));
        });
        request.on('error', reject);
    });
}

function getSvgFill(el) {
    const fillAttr = el.getAttribute('fill');
    if (fillAttr) return fillAttr;
    const style = el.getAttribute('style') || '';
    const m = style.match(/fill:\s*([^;]+)/);
    return m ? m[1].trim() : null;
}

function getSvgFontSize(el) {
    const v = el.getAttribute('font-size');
    if (v) {
        const n = parseFloat(v);
        if (Number.isFinite(n)) return n;
    }
    const style = el.getAttribute('style') || '';
    const m = style.match(/font-size:\s*([0-9.]+)/);
    if (m) {
        const n = parseFloat(m[1]);
        if (Number.isFinite(n)) return n;
    }
    return 16;
}

function toNum(v, fallback = 0) {
    const n = parseFloat(v);
    return Number.isFinite(n) ? n : fallback;
}

function removeClipPathsFromDoc(doc) {
    // 1) clip-path Attribute von allen Elementen entfernen
    const all = doc.getElementsByTagName('*');
    for (let i = 0; i < all.length; i++) {
        const el = all[i];
        if (el && el.hasAttribute && el.hasAttribute('clip-path')) {
            el.removeAttribute('clip-path');
        }
    }
    // 2) <clipPath> Elemente entfernen
    const clips = toArray(doc.getElementsByTagName('clipPath'));
    for (const c of clips) {
        if (c && c.parentNode) c.parentNode.removeChild(c);
    }
}

/**
 * Konvertiert ein Amazon SVG mit externen Fonts zu einem pfad-basierten SVG.
 * Nutzt opentype.js um externe Fonts zu laden und Text-Elemente in Pfade umzuwandeln.
 * Entfernt anschließend <defs>, @font-face und alle clipPath-Elemente.
 */
/**
 * Extrahiert font-family aus einem SVG-Element (Attribut oder style)
 * und normalisiert Quotes.
 */
function getSvgFontFamily(el) {
    // Direktes Attribut
    let family = el.getAttribute('font-family');
    if (!family) {
        // Im style-Attribut suchen
        const style = el.getAttribute('style') || '';
        const m = style.match(/font-family:\s*['"]?([^;'"]+?)['"]?\s*(?:;|$)/);
        if (m) family = m[1].trim();
    }
    if (!family) return null;
    // Quotes normalisieren: 'Great Vibes' → Great Vibes
    return family.replace(/^['"]|['"]$/g, '').trim();
}

async function convertAmazonSvgWithOpentype(svgString, localFonts = {}) {
    const fontMap = parseFontFacesFromSvg(svgString);
    const localFontCache = new Map(); // family → opentype font (für diesen Request)

    const doc = new DOMParser().parseFromString(svgString, 'image/svg+xml');
    const texts = toArray(doc.getElementsByTagName('text'));
    const originalTextCount = texts.length;

    let convertedCount = 0;

    for (const textEl of texts) {
        const family = getSvgFontFamily(textEl);
        if (!family) {
            console.warn('[convert-amazon-svg] Text element has no font-family, skipping');
            continue;
        }

        let font = localFontCache.get(family);
        if (!font) {
            // 1. Versuch: @font-face URL aus dem SVG
            const fontUrl = fontMap.get(family);
            if (fontUrl) {
                try {
                    font = await loadOpentypeFontFromUrl(fontUrl);
                    localFontCache.set(family, font);
                } catch (e) {
                    console.warn(`[convert-amazon-svg] Failed to load font from SVG URL ${family}: ${e.message}`);
                }
            }

            // 2. Versuch: Lokaler User-Font (hochgeladen vom Kunden)
            if (!font && localFonts[family]) {
                try {
                    const localPath = localFonts[family].path;
                    if (localPath && fs.existsSync(localPath)) {
                        const buffer = fs.readFileSync(localPath);
                        const ab = buffer.buffer.slice(buffer.byteOffset, buffer.byteOffset + buffer.byteLength);
                        font = opentype.parse(ab);
                        localFontCache.set(family, font);
                        console.log(`[convert-amazon-svg] Using local user font for: ${family} (${localPath})`);
                    }
                } catch (e) {
                    console.warn(`[convert-amazon-svg] Failed to load local font ${family}: ${e.message}`);
                }
            }

            // 3. Versuch: Fallback lokaler System-Font (Go Noto Kurrent)
            if (!font) {
                // __dirname ist zuverlässiger als process.cwd()
                const fallbackPath = path.join(__dirname, '..', 'assets', 'fonts', 'Go Noto Kurrent-Regular.ttf');
                const fallbackAlt = path.join(process.cwd(), 'assets', 'fonts', 'Go Noto Kurrent-Regular.ttf');
                const resolvedFallback = fs.existsSync(fallbackPath) ? fallbackPath : (fs.existsSync(fallbackAlt) ? fallbackAlt : null);
                console.log(`[convert-amazon-svg] Fallback path: ${fallbackPath} (exists: ${fs.existsSync(fallbackPath)}), alt: ${fallbackAlt} (exists: ${fs.existsSync(fallbackAlt)})`);
                if (resolvedFallback) {
                    try {
                        const buffer = fs.readFileSync(resolvedFallback);
                        const ab = buffer.buffer.slice(buffer.byteOffset, buffer.byteOffset + buffer.byteLength);
                        font = opentype.parse(ab);
                        localFontCache.set(family, font);
                        console.warn(`[convert-amazon-svg] No font found for "${family}", using fallback font`);
                    } catch (e) {
                        console.warn(`[convert-amazon-svg] Fallback font also failed for ${family}: ${e.message}`);
                    }
                } else {
                    console.warn(`[convert-amazon-svg] No font URL and no local font found for family: ${family}, cwd: ${process.cwd()}, __dirname: ${__dirname}`);
                    continue;
                }
            }
        }

        if (!font) {
            continue;
        }

        const fontSize = getSvgFontSize(textEl);
        const fill = getSvgFill(textEl);

        const parent = textEl.parentNode;
        const wrapper = doc.createElement('g');

        const tspans = toArray(textEl.getElementsByTagName('tspan'));

        if (tspans.length) {
            for (const tspan of tspans) {
                const txt = tspan.textContent || '';
                if (!txt) continue;

                const x = toNum(tspan.getAttribute('x'), 0);
                const y = toNum(tspan.getAttribute('y'), 0);

                const pathObj = font.getPath(txt, x, y, fontSize);
                const d = pathObj.toPathData(5);

                const p = doc.createElement('path');
                p.setAttribute('d', d);
                if (fill) p.setAttribute('fill', fill);

                wrapper.appendChild(p);
            }
        } else {
            // Fallback: kein tspan
            const txt = textEl.textContent || '';
            if (txt) {
                const x = toNum(textEl.getAttribute('x'), 0);
                const y = toNum(textEl.getAttribute('y'), 0);

                const pathObj = font.getPath(txt, x, y, fontSize);
                const d = pathObj.toPathData(5);

                const p = doc.createElement('path');
                p.setAttribute('d', d);
                if (fill) p.setAttribute('fill', fill);

                wrapper.appendChild(p);
            }
        }

        parent.replaceChild(wrapper, textEl);
        convertedCount++;
    }

    // Nur @font-face CSS-Regeln entfernen, aber <defs> UND clipPaths BEHALTEN!
    // Amazon SVG nutzt clipPaths um weiße Hintergrundrechtecke zu verbergen –
    // entfernen wir sie, werden diese Rechtecke sichtbar und überdecken den Text.
    const styles = toArray(doc.getElementsByTagName('style'));
    for (const styleEl of styles) {
        if (styleEl && styleEl.textContent) {
            // @font-face Regeln entfernen, Rest behalten
            styleEl.textContent = styleEl.textContent.replace(/@font-face\s*\{[^}]*\}/g, '');
        }
    }

    return {
        svgContent: new XMLSerializer().serializeToString(doc),
        textCount: convertedCount,
        originalTextCount: originalTextCount
    };
}

// ─── mask-fit Logik (SVG skalieren + zentrieren mit Padding) ─────────────────

function parseViewBox(svgEl) {
    const vb = svgEl.getAttribute('viewBox');
    if (vb) {
        const parts = vb.trim().split(/[\s,]+/).map(Number);
        if (parts.length === 4 && parts.every(Number.isFinite)) {
            return {x: parts[0], y: parts[1], w: parts[2], h: parts[3]};
        }
    }
    const w = parseFloat(svgEl.getAttribute('width') || '');
    const h = parseFloat(svgEl.getAttribute('height') || '');
    if (Number.isFinite(w) && Number.isFinite(h) && w > 0 && h > 0) {
        return {x: 0, y: 0, w, h};
    }
    return {x: 0, y: 0, w: 100, h: 100};
}

function ensureDefsMaskFit(doc, svgEl) {
    const existing = toArray(svgEl.getElementsByTagName('defs'))[0];
    if (existing) return existing;
    const newDefs = doc.createElement('defs');
    const first = svgEl.firstChild;
    if (first) svgEl.insertBefore(newDefs, first);
    else svgEl.appendChild(newDefs);
    return newDefs;
}

function moveAllChildrenIntoGroup(doc, srcSvgEl) {
    const g = doc.createElement('g');
    const children = [];
    for (let n = srcSvgEl.firstChild; n; n = n.nextSibling) {
        children.push(n);
    }
    for (const node of children) {
        if (node.nodeType === 1 && node.tagName === 'defs') continue;
        srcSvgEl.removeChild(node);
        g.appendChild(node);
    }
    return g;
}

function createFramedSvg(doc, srcSvgEl, targetW, targetH, paddingPercent) {
    const srcVB = parseViewBox(srcSvgEl);
    const padX = (targetW * (paddingPercent / 100));
    const padY = (targetH * (paddingPercent / 100));
    const innerW = Math.max(0, targetW - 2 * padX);
    const innerH = Math.max(0, targetH - 2 * padY);
    const scale = Math.min(innerW / srcVB.w, innerH / srcVB.h);
    const contentW = srcVB.w * scale;
    const contentH = srcVB.h * scale;
    const offsetX = padX + (innerW - contentW) / 2;
    const offsetY = padY + (innerH - contentH) / 2;

    const outSvg = doc.createElement('svg');
    outSvg.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    outSvg.setAttribute('version', '1.1');
    outSvg.setAttribute('width', String(targetW));
    outSvg.setAttribute('height', String(targetH));
    outSvg.setAttribute('viewBox', `0 0 ${targetW} ${targetH}`);
    outSvg.setAttribute('xml:space', 'preserve');

    const defs = ensureDefsMaskFit(doc, outSvg);
    const clipId = `clip_pad_${Math.random().toString(16).slice(2)}`;
    const clipPathEl = doc.createElement('clipPath');
    clipPathEl.setAttribute('id', clipId);
    const rect = doc.createElement('rect');
    rect.setAttribute('x', String(padX));
    rect.setAttribute('y', String(padY));
    rect.setAttribute('width', String(innerW));
    rect.setAttribute('height', String(innerH));
    clipPathEl.appendChild(rect);
    defs.appendChild(clipPathEl);

    const contentGroup = moveAllChildrenIntoGroup(doc, srcSvgEl);
    const transform =
        `translate(${offsetX} ${offsetY}) ` +
        `scale(${scale}) ` +
        `translate(${-srcVB.x} ${-srcVB.y})`;
    const fittedGroup = doc.createElement('g');
    fittedGroup.setAttribute('transform', transform);
    fittedGroup.setAttribute('clip-path', `url(#${clipId})`);
    fittedGroup.appendChild(contentGroup);
    outSvg.appendChild(fittedGroup);
    return outSvg;
}

function applyMaskFit(svgString, paddingPercent) {
    const doc = new DOMParser().parseFromString(svgString, 'image/svg+xml');
    const srcSvg = doc.getElementsByTagName('svg').item(0);
    if (!srcSvg) throw new Error('No <svg> root found in input');
    const srcVB = parseViewBox(srcSvg);
    const outSvg = createFramedSvg(doc, srcSvg, srcVB.w, srcVB.h, paddingPercent);
    return new XMLSerializer().serializeToString(outSvg);
}

// ─── Express Endpoints ───────────────────────────────────────────────────────

app.get('/health', (req, res) => {
    const usage = process.memoryUsage();
    res.json({
        status: 'ok',
        uptime: process.uptime(),
        memory: {
            used: Math.round(usage.heapUsed / 1024 / 1024) + 'MB',
            total: Math.round(usage.heapTotal / 1024 / 1024) + 'MB'
        },
        fontCacheSize: fontCache.size,
        opentypeFontCacheSize: opentypeFontCache.size,
        cwd: process.cwd()
    });
});

function calculatePathBoundingBox(pathData) {
    if (!pathData) return {x: 0, y: 0, width: 0, height: 0};

    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    const coords = pathData.match(/-?\d+\.?\d*/g);
    if (!coords) return {x: 0, y: 0, width: 0, height: 0};

    for (let i = 0; i < coords.length; i += 2) {
        if (i + 1 < coords.length) {
            const x = parseFloat(coords[i]);
            const y = parseFloat(coords[i + 1]);
            if (!isNaN(x) && !isNaN(y)) {
                minX = Math.min(minX, x);
                minY = Math.min(minY, y);
                maxX = Math.max(maxX, x);
                maxY = Math.max(maxY, y);
            }
        }
    }

    if (minX === Infinity) {
        return {x: 0, y: 0, width: 0, height: 0};
    }
    return { x: minX, y: minY, width: maxX - minX, height: maxY - minY };
}

function loadFont(fontPath) {
    if (fontCache.has(fontPath)) {
        return fontCache.get(fontPath);
    }
    const textToSVG = TextToSVG.loadSync(fontPath);
    if (fontCache.size >= MAX_FONT_CACHE_SIZE) {
        const firstKey = fontCache.keys().next().value;
        fontCache.delete(firstKey);
    }
    fontCache.set(fontPath, textToSVG);
    return textToSVG;
}

/**
 * POST /convert-amazon-svg
 *
 * Konvertiert ein Amazon Custom SVG (mit externen Fonts via @font-face URL)
 * zu einem standalone pfad-basierten SVG.
 * Nutzt opentype.js für korrekte Textkonvertierung.
 */
app.post('/convert-amazon-svg', async (req, res) => {
    try {
        checkMemory();

        const {svgContent} = req.body;

        if (!svgContent) {
            return res.status(400).json({error: 'Missing required parameter: svgContent'});
        }

        console.log('[convert-amazon-svg] Processing Amazon SVG with opentype.js');

        const localFonts = req.body.localFonts || {};
        const localFontKeys = Object.keys(localFonts);
        console.log(`[convert-amazon-svg] localFonts received: ${localFontKeys.length} fonts: ${localFontKeys.join(', ')}`);
        const result = await convertAmazonSvgWithOpentype(svgContent, localFonts);

        console.log(`[convert-amazon-svg] Conversion completed: ${result.textCount}/${result.originalTextCount} texts converted`);

        res.json({
            svgContent: result.svgContent,
            converted: result.textCount > 0,
            textCount: result.textCount,
            totalTextElements: result.originalTextCount
        });

    } catch (error) {
        console.error('Error converting Amazon SVG:', error);
        res.status(500).json({error: 'Amazon SVG conversion failed: ' + error.message});
    }
});

/**
 * POST /mask-fit
 *
 * Skaliert ein SVG mit Padding (mask-fit).
 * paddingPercent kann auch negativ sein (= Vergrößerung über den Rand hinaus).
 */
app.post('/mask-fit', (req, res) => {
    try {
        checkMemory();

        const {svgContent, paddingPercent} = req.body;

        if (!svgContent) {
            return res.status(400).json({error: 'Missing required parameter: svgContent'});
        }

        const padding = Number(paddingPercent ?? 0);
        if (!Number.isFinite(padding)) {
            return res.status(400).json({error: 'paddingPercent must be a finite number'});
        }

        console.log(`[mask-fit] Applying mask-fit with padding ${padding}%`);

        const result = applyMaskFit(svgContent, padding);

        res.json({
            svgContent: result,
            paddingPercent: padding
        });

    } catch (error) {
        console.error('Error applying mask-fit:', error);
        res.status(500).json({error: 'Mask-fit failed: ' + error.message});
    }
});

/**
 * POST /convert-svg
 *
 * Konvertiert Text-Elemente in einem SVG zu Pfaden (für interne Nutzung).
 * Nutzt text-to-svg mit lokalen Fonts.
 */
app.post('/convert-svg', (req, res) => {
    try {
        checkMemory();

        const {svgContent} = req.body;

        if (!svgContent) {
            return res.status(400).json({error: 'Missing required parameter: svgContent'});
        }

        // Finde alle Text-Elemente mit Regex
        const textRegex = /<text([^>]*)>([^<]*)<\/text>/g;
        const matches = [...svgContent.matchAll(textRegex)];

        if (matches.length === 0) {
            // Kein Text zum Konvertieren
            return res.json({
                svgContent: svgContent,
                converted: false,
                textCount: 0
            });
        }

        let modifiedSvg = svgContent;
        let convertedCount = 0;

        // Konvertiere jeden Text-Element zu Pfad
        for (const match of matches) {
            const fullMatch = match[0];
            const attributes = match[1];
            const textContent = match[2];

            // Extrahiere Attribute
            const fontSizeMatch = attributes.match(/font-size="?([0-9.]+)"?/);
            const fontFamilyMatch = attributes.match(/font-family="?([^"]+)"?/);
            const xMatch = attributes.match(/x="?([0-9.-]+)"?/);
            const yMatch = attributes.match(/y="?([0-9.-]+)"?/);
            const fillMatch = attributes.match(/fill="?([^"]+)"?/);
            const textAnchorMatch = attributes.match(/text-anchor="?([^"]+)"?/);

            const fontSize = fontSizeMatch ? parseFloat(fontSizeMatch[1]) : 12;
            const fontFamily = fontFamilyMatch ? fontFamilyMatch[1] : 'Go Noto Kurrent-Regular';
            const x = xMatch ? parseFloat(xMatch[1]) : 0;
            const y = yMatch ? parseFloat(yMatch[1]) : 0;
            const fill = fillMatch ? fillMatch[1] : 'black';
            const textAnchor = textAnchorMatch ? textAnchorMatch[1] : 'start';

            // Font-Pfad auflösen - verwende Standardfont als Fallback
            const fontFileName = fontFamily.includes('.ttf') ? fontFamily : `${fontFamily}.ttf`;
            const fontPath = path.join(process.cwd(), 'assets', 'fonts', fontFileName);
            const resolvedFontPath = fs.existsSync(fontPath) ? fontPath :
                path.join(process.cwd(), 'assets', 'fonts', 'Go Noto Kurrent-Regular.ttf');

            if (!fs.existsSync(resolvedFontPath)) {
                console.warn('[convert-svg] Font not found, skipping:', fontFamily);
                continue;
            }

            try {
                const textToSVG = loadFont(resolvedFontPath);

                // Map text-anchor to text-to-svg anchor format
                let anchor = 'left baseline';
                if (textAnchor === 'middle') {
                    anchor = 'center baseline';
                } else if (textAnchor === 'end') {
                    anchor = 'right baseline';
                }

                const options = {
                    x: 0,
                    y: 0,
                    fontSize: fontSize,
                    anchor: anchor,
                    attributes: {fill: fill}
                };

                // getSVG gibt das komplette SVG zurück, wir extrahieren nur die Pfad-Daten
                const svg = textToSVG.getSVG(textContent, options);
                const pathMatch = svg.match(/<path[^>]*d="([^"]*)"/);

                if (pathMatch && pathMatch[1]) {
                    const pathData = pathMatch[1];
                    // Erstelle Path-Element mit Transformation
                    const pathElement = `<path d="${pathData}" fill="${fill}" transform="translate(${x},${y})"/>`;

                    // Ersetze Text-Element mit Path
                    modifiedSvg = modifiedSvg.replace(fullMatch, pathElement);
                    convertedCount++;
                }
            } catch (e) {
                console.warn('[convert-svg] Failed to convert text element:', e.message);
            }
        }

        res.json({
            svgContent: modifiedSvg,
            converted: convertedCount > 0,
            textCount: convertedCount
        });

    } catch (error) {
        console.error('Error converting SVG text to paths:', error);
        res.status(500).json({error: 'SVG text conversion failed: ' + error.message});
    }
});

/**
 * POST /convert
 *
 * Konvertiert Text zu SVG-Pfaden mit einem lokalen Font.
 */
app.post('/convert', (req, res) => {
    try {
        checkMemory();

        const { text, fontPath, fontSize, booleanUnion = true } = req.body;

        if (!text || !fontPath || !fontSize) {
            return res.status(400).json({ error: 'Missing required parameters: text, fontPath, fontSize' });
        }
        if (text.length > 1000) {
            return res.status(400).json({ error: 'Text too long' });
        }
        if (parseFloat(fontSize) > 500 || parseFloat(fontSize) < 1) {
            return res.status(400).json({ error: 'Invalid font size' });
        }

        // Logging + Pfadauflösung
        const resolvedFontPath = resolveFontPath(fontPath);
        console.log('[text-to-svg] fontPath incoming:', fontPath, 'resolved:', resolvedFontPath, 'exists:', !!resolvedFontPath);

        if (!resolvedFontPath) {
            return res.status(400).json({ error: `Font file not found`, received: fontPath });
        }

        const textToSVG = loadFont(resolvedFontPath);

        const options = {
            x: 0,
            y: 0,
            fontSize: parseFloat(fontSize),
            anchor: 'left baseline',
            attributes: { fill: 'black' }
        };

        const svg = textToSVG.getSVG(text, options);
        const metrics = textToSVG.getMetrics(text, options);

        const pathMatches = Array.from(svg.matchAll(/<path[^>]*d="([^"]*)"/g));
        const pathsArray = pathMatches.map(m => m[1]);

        let finalPathData = pathsArray.join(' ');
        let unionApplied = false;

        if (booleanUnion && pathsArray.length) {
            try {
                finalPathData = unionSvgPaths(pathsArray, { booleanUnion: true });
                unionApplied = !!finalPathData && finalPathData.length > 0;
            } catch (e) {
                console.warn('[text-to-svg] union failed, using original paths:', e?.message || e);
                finalPathData = pathsArray.join(' ');
                unionApplied = false;
            }
        }

        console.log('[text-to-svg] unionApplied:', unionApplied, '| parts:', pathsArray.length, '| len before:', (pathsArray.join(' ').length || 0), '| len after:', (finalPathData ? finalPathData.length : 0));

        // Wenn kein Pfad herauskam, deutlich zurückmelden
        if (!finalPathData) {
            return res.status(422).json({
                error: 'No path generated for text with provided font',
                details: { fontPath: resolvedFontPath }
            });
        }

        const actualBbox = calculatePathBoundingBox(finalPathData);

        const svgUnified =
            `<svg xmlns="http://www.w3.org/2000/svg" width="${actualBbox.width}" height="${actualBbox.height}">` +
            `<path d="${finalPathData}" fill="black"/></svg>`;

        const fontBbox = {
            x: metrics.x,
            y: metrics.y,
            width: metrics.width,
            height: metrics.height,
            actualBoundingBoxAscent: metrics.actualBoundingBoxAscent,
            actualBoundingBoxDescent: metrics.actualBoundingBoxDescent,
            actualBoundingBoxLeft: metrics.actualBoundingBoxLeft,
            actualBoundingBoxRight: metrics.actualBoundingBoxRight
        };

        const result = {
            pathData: finalPathData,
            svg: svgUnified,
            metrics: metrics,
            bbox: actualBbox,
            fontBbox: fontBbox,
            centerY: (metrics.ascender + metrics.descender) / 2,
            unionApplied
        };

        res.json(result);

    } catch (error) {
        console.error('Error converting text to SVG:', error);
        res.status(500).json({ error: 'Text-to-SVG conversion failed: ' + error.message });
    }
});

app.use((err, req, res, next) => {
    console.error('Server error:', err);
    res.status(500).json({error: 'Internal server error'});
});

process.on('SIGTERM', () => { console.log('SIGTERM received, shutting down gracefully'); process.exit(0); });
process.on('SIGINT', () => { console.log('SIGINT received, shutting down gracefully'); process.exit(0); });

app.listen(PORT, () => {
    console.log(`Text-to-SVG server running on port ${PORT}`);
    console.log(`Health check: http://localhost:${PORT}/health`);
    console.log(`Convert endpoint: POST http://localhost:${PORT}/convert`);
    console.log(`Amazon SVG convert endpoint: POST http://localhost:${PORT}/convert-amazon-svg (opentype.js)`);
    console.log(`Mask-fit endpoint: POST http://localhost:${PORT}/mask-fit`);
});
