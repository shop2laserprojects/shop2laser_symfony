module.exports = {
  plugins: [
    // Entferne XML-Deklarationen und Doctypes
    'removeDoctype',
    'removeXMLProcInst',
    'removeComments',
    'removeMetadata',
    'removeEditorsNSData',
    
    // Bereinige Attribute und Styles
    'cleanupAttrs',
    'mergeStyles',
    'inlineStyles',
    'minifyStyles',
    'cleanupIds', // Korrigierter Name für SVGO 4.x
    'removeUselessDefs',
    'cleanupNumericValues',
    'convertColors',
    'removeUnknownsAndDefaults',
    'removeNonInheritableGroupAttrs',
    'removeUselessStrokeAndFill',
    
    // WICHTIG: ViewBox NICHT entfernen - wird für korrekte Skalierung benötigt
    {
      name: 'removeViewBox',
      active: false
    },
    
    'cleanupEnableBackground',
    'removeHiddenElems',
    'removeEmptyText',
    'convertShapeToPath',
    'convertEllipseToCircle',
    'moveElemsAttrsToGroup',
    'moveGroupAttrsToElems',
    'collapseGroups',
    //'convertPathData', Babyaugen fehlen
    'convertTransform',
    'removeEmptyAttrs',
    'removeEmptyContainers',
    'mergePaths',

    'removeUnusedNS',
    'sortAttrs',
    'sortDefsChildren',
    
    // Entferne Titel und Beschreibungen (können Sicherheitsrisiken darstellen)
    'removeTitle',
    'removeDesc'
  ],
  
  // Zusätzliche Konfiguration
  multipass: true, // Mehrere Durchläufe für bessere Optimierung
  floatPrecision: 2, // Präzision für Fließkommazahlen
  
  // Sicherheitseinstellungen
  js2svg: {
    indent: 0, // Keine Einrückung für kleinere Dateien
    pretty: false // Keine Formatierung für kleinere Dateien
  }
};
