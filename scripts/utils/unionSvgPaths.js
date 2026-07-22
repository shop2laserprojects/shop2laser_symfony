// JavaScript
const paper = require('paper');
const { createCanvas } = require('canvas');

/**
 * Vereint 1..n SVG-Pfade (d-Attribute) per Boolean-Union.
 * - paths: string | string[]
 * - options.booleanUnion: true => echte Union; false => nur zusammenfassen
 * Rückgabe: einzelner pathData-String.
 */
function unionSvgPaths(paths, options = { booleanUnion: true }) {
    const input = Array.isArray(paths) ? paths.filter(Boolean) : [paths].filter(Boolean);
    if (!input.length) return '';

    // Paper.js initialisieren
    const canvas = createCanvas(1, 1);
    paper.setup(canvas);

    // Hilfsfunktion: d-Attribut robust in ein Paper-Item (Path/CompoundPath/Group) wandeln
    function makeItemFromPathData(d) {
        // importSVG kann mehrere Subpfade korrekt interpretieren
        const svgString = `<svg xmlns="http://www.w3.org/2000/svg"><path d="${d}"/></svg>`;
        const imported = paper.project.importSVG(svgString, { insert: false, expandShapes: true });
        // importSVG kann Group zurückgeben; in dem Fall vereinheitlichen wir auf CompoundPath
        if (!imported) return null;

        // Alles zu CompoundPath konvertieren
        let compound = null;
        if (imported instanceof paper.CompoundPath) {
            compound = imported;
        } else if (imported instanceof paper.Path) {
            compound = new paper.CompoundPath({ insert: true });
            compound.addChild(imported);
        } else if (imported instanceof paper.Group) {
            compound = new paper.CompoundPath({ insert: true });
            imported.children.forEach((child) => {
                if (child instanceof paper.Path) {
                    compound.addChild(child);
                } else if (child instanceof paper.CompoundPath) {
                    // Kinder des CompoundPath übernehmen
                    child.children.forEach((c) => compound.addChild(c));
                    child.remove();
                } else {
                    child.remove(); // andere Typen ignorieren
                }
            });
            imported.remove();
        }

        if (compound) {
            compound.fillRule = 'nonzero';
            compound.strokeColor = null;

            // WICHTIG: Alle Unterpfade schließen, sonst funktionieren Boolean-Operationen nicht zuverlässig
            // (SVG füllt offene Pfade implizit, Paper.js verlangt geschlossene Pfade).
            if (compound.children && compound.children.length) {
                compound.children.forEach((child) => {
                    try {
                        if (child && child.segments && child.segments.length > 1 && !child.closed) {
                            // schließt den Pfad sauber (fügt ggf. eine Schluss‑Kante hinzu)
                            child.closePath(true);
                        }
                    } catch (_) {
                        // Fallback
                        try { child.closed = true; } catch (__) {}
                    }
                    // Clean up self-intersections and normalize winding
                    try { if (child.segments && child.segments.length) { child.resolveCrossings(); } } catch (_) {}
                    try { child.reorient(true); } catch (_) {}
                    // sicherstellen, dass wir wirklich eine gefüllte Fläche für Unite haben
                    try { child.strokeWidth = 0; } catch (__) {}
                    try { child.fillColor = new paper.Color('black'); } catch (__) {}
                });
            } else {
                // falls es doch nur ein einzelner Path ist
                try {
                    if (compound.segments && compound.segments.length > 1 && !compound.closed) {
                        compound.closePath(true);
                    }
                    // Clean up self-intersections and normalize winding
                    try { if (compound.segments && compound.segments.length) { compound.resolveCrossings(); } } catch (_) {}
                    try { compound.reorient(true); } catch (_) {}
                    compound.strokeWidth = 0;
                    compound.fillColor = new paper.Color('black');
                } catch (_) {}
            }
        }
        return compound;
    }

    // Alle Eingänge importieren
    const items = input.map(makeItemFromPathData).filter(Boolean);
    if (!items.length) return '';

    // Kein Boolean-Union? -> nur zusammenfassen
    if (!options.booleanUnion) {
        const combined = new paper.CompoundPath({ insert: false });
        combined.fillRule = 'nonzero';
        items.forEach((cp) => {
            // Kinder in combined übernehmen
            cp.children.forEach((c) => combined.addChild(c));
            cp.remove();
        });
        const out = combined.pathData || '';
        combined.remove();
        return out;
    }

    // Boolean-Union:
    // 1) Wenn es mehrere Items gibt, vereinige sie nacheinander.
    // 2) Wenn es nur ein Item gibt, aber es mehrere Kinder enthält, vereinige die Kinder.
    let united = null;

    if (items.length > 1) {
        items.forEach((cp) => {
            // Wenn das Item mehrere Kinder hat, vorher intern vereinigen
            if (cp.children && cp.children.length > 1) {
                let childUnion = cp.children[0];
                for (let i = 1; i < cp.children.length; i++) {
                    childUnion = childUnion.unite(cp.children[i]);
                }
                cp.remove(); // alten CompoundPath entsorgen
                united = united ? united.unite(childUnion) : childUnion;
            } else {
                const single = cp.children?.[0] || cp;
                united = united ? united.unite(single) : single;
                if (cp !== single) cp.remove();
            }
        });
    } else {
        // Nur ein Item: Kinder vereinigen (Glyphen, Löcher etc.)
        const cp = items[0];
        if (cp.children && cp.children.length > 1) {
            let childUnion = cp.children[0];
            for (let i = 1; i < cp.children.length; i++) {
                childUnion = childUnion.unite(cp.children[i]);
            }
            cp.remove();
            united = childUnion;
        } else {
            // Nichts zu vereinigen
            united = cp.children?.[0] || cp;
        }
    }

    if (!united) return '';

    // Optional: Pfad vereinfachen, wenn sehr groß
    try {
        if (united.segments && united.segments.length > 2000) {
            united.simplify(0.01);
        }
    } catch (_) {}

    const result = united.pathData || '';
    // Aufräumen
    united.remove();
    paper.project.clear();

    return result;
}

module.exports = { unionSvgPaths };