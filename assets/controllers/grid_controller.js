import {Controller} from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        "workSurfaceWidth",
        "workSurfaceHeight",
        "startMarginTop",
        "startMarginLeft",
        "columnsMax",
        "rowsMax",
        "columnMargin",
        "rowMargin",
        "preview",
        "productSelect",
        "orientationSelect",
        "laserSelect",
        "productCount",
        "maxColumnsDisplay",
        "maxRowsDisplay",
        "maxStartMarginTopDisplay",
        "maxStartMarginLeftDisplay",
        "testOrdersForm",
        "testOrdersButton",
        "testOrdersMessage",
        "previewButton",
        "form"
    ];

    static values = {
        productWidth: Number,
        productHeight: Number,
        orientation: String,
        maxPreviewWidth: Number,
        maxPreviewHeight: Number
    };

    // Hilfsmethode um zu prüfen ob Imperial-System aktiv ist
    get isImperialSystem() {
        // Prüfe ob ein unit-converter Container mit imperial-value="true" existiert
        const unitConverterElement = this.element.querySelector('[data-unit-converter-imperial-value="true"]');
        return unitConverterElement !== null;
    }

    // Konvertiert mm zu Inch wenn nötig
    convertToDisplayUnit(valueInMm) {
        if (this.isImperialSystem) {
            return valueInMm / 25.4; // mm zu Inch
        }
        return valueInMm;
    }

    // Konvertiert von Display-Unit zu mm wenn nötig
    convertFromDisplayUnit(displayValue) {
        if (this.isImperialSystem) {
            return displayValue * 25.4; // Inch zu mm
        }
        return displayValue;
    }

    // Setzt Max-Werte für Input-Felder unter Berücksichtigung des Unit-Converter-Systems
    setMaxValueForInput(originalInput, maxValueMm, maxValueDisplay) {
        // Setze max auf das versteckte mm-Input
        originalInput.setAttribute('max', maxValueMm);
        
        // Prüfe und korrigiere den aktuellen Wert im mm-Input
        const currentValueMm = parseFloat(originalInput.value || 0);
        if (currentValueMm > maxValueMm) {
            originalInput.value = Math.round(maxValueMm * 10) / 10;
            // Trigger input event damit Unit-Converter reagiert
            originalInput.dispatchEvent(new Event('input', {bubbles: true}));
        }

        // Wenn Imperial-System aktiv ist, finde das sichtbare Inch-Input
        if (this.isImperialSystem) {
            // Das sichtbare Input ist das vorherige Sibling des versteckten Inputs
            const visibleInput = originalInput.previousElementSibling;
            if (visibleInput && visibleInput.type === 'number') {
                visibleInput.setAttribute('max', maxValueDisplay);
                
                // Prüfe und korrigiere den aktuellen Wert im Inch-Input
                const currentValueInch = parseFloat(visibleInput.value || 0);
                if (currentValueInch > maxValueDisplay) {
                    visibleInput.value = Math.round(maxValueDisplay * 10) / 10;
                    // Trigger input event damit die Synchronisation funktioniert
                    visibleInput.dispatchEvent(new Event('input', {bubbles: true}));
                }
            }
        }
    }

    // Validiere und korrigiere Eingabewerte
    enforceMinimumValues(event) {
        const input = event.target;
        
        // Validierung für Spalten und Zeilen (mindestens 1)
        if (input.matches('[data-grid-target="columnsMax"], [data-grid-target="rowsMax"]')) {
            const value = parseInt(input.value, 10) || 0;
            if (value < 1) {
                input.value = 1;
                // Aktualisiere die Vorschau und Berechnungen
                this.calculateAndUpdateMaxGrid();
                this.updatePreview();
                this.updateProductCount();
            }
        }
        
        // Validierung für Startabstände (nicht über Maximum)
        if (input.matches('[data-grid-target="startMarginTop"], [data-grid-target="startMarginLeft"]')) {
            const value = parseFloat(input.value) || 0;
            const maxValue = parseFloat(input.getAttribute('max')) || 3000;
            
            if (value > maxValue) {
                input.value = Math.round(maxValue * 10) / 10;
                // Aktualisiere die Vorschau nach der Korrektur
                this.updatePreview();
                this.updateProductCount();
            }
            
            // Mindestens 0
            if (value < 0) {
                input.value = 0;
                this.updatePreview();
                this.updateProductCount();
            }
        }
    }

    connect() {
        // Responsive: set maxPreviewWidthValue and maxPreviewHeightValue to parent container size if possible
        if (!this.hasMaxPreviewWidthValue) {
            this.maxPreviewWidthValue = this.previewTarget.offsetParent?.offsetWidth || 600;
        }
        if (!this.hasMaxPreviewHeightValue) {
            this.maxPreviewHeightValue = this.previewTarget.offsetParent?.offsetHeight || 400;
        }
        this.syncProductDimensionsFromSelect();
        this.element.addEventListener('input', () => {
            this.calculateAndUpdateMaxGrid();
            this.updatePreview();
        });
        this.element.addEventListener('product-selection-changed', (event) => this.onProductSelectionChanged(event));
        if (this.hasProductSelectTarget) {
            this.productSelectTarget.addEventListener('change', () => this.onProductChange());
        }
        if (this.hasOrientationSelectTarget) {
            this.orientationSelectTarget.addEventListener('change', () => this.onOrientationChange());
        }
        if (this.hasLaserSelectTarget) {
            this.laserSelectTarget.addEventListener('change', () => this.onLaserChange());
        }
        this.updatePreview();
        this.updateProductCount();
        this.calculateAndUpdateMaxGrid();
        this.updatePreviewButtonState();

        // Fügen Sie diesen Event-Listener hinzu:
        this.element.addEventListener('blur', (event) => this.enforceMinimumValues(event), true);

        // Event-Listener für beide Events hinzufügen
        window.addEventListener('products-changed', (event) => {
            console.log('products-changed event received');
            this.handleProductChange(event.detail);
        });

        this.element.addEventListener('product-selection-changed', (event) => {
            console.log('product-selection-changed event received');
            this.handleProductChange(event.detail);
        });
    }

    // Neue Methode zum Behandeln der Produktänderungen
    handleProductChange(detail) {
        // Aktualisiere die Produktdimensionen
        this.productWidthValue = detail.filterWidth || 0;
        this.productHeightValue = detail.filterHeight || 0;

        // Setze Spalten und Zeilen auf 1, wenn keine Produkte ausgewählt sind
        if (this.productWidthValue === 0 || this.productHeightValue === 0) {
            if (this.hasColumnsMaxTarget) {
                this.columnsMaxTarget.value = 1;
            }
            if (this.hasRowsMaxTarget) {
                this.rowsMaxTarget.value = 1;
            }
        }

        // Aktualisiere die Vorschau und andere Werte
        this.calculateAndUpdateMaxGrid();
        this.updatePreview();
        this.updateProductCount();
        this.updatePreviewButtonState();
        
        // Auto-Save: Speichere das Grid automatisch wenn Produkte ausgewählt werden
        this.autoSaveGrid();
    }

    syncProductDimensionsFromSelect() {
        if (!this.hasProductSelectTarget) return;
        const option = this.productSelectTarget.selectedOptions[0];
        if (!option) return;
        const w = parseFloat(option.dataset.width || 0);
        const h = parseFloat(option.dataset.height || 0);
        this.productWidthValue = w;
        this.productHeightValue = h;
    }

    onProductChange() {
        this.syncProductDimensionsFromSelect();
        this.updatePreview();
    }

    onOrientationChange() {
        this.orientationValue = this.orientationSelectTarget.value;
        this.updatePreview();
    }

    onLaserChange() {
        if (!this.hasLaserSelectTarget) return;

        const selectedOption = this.laserSelectTarget.selectedOptions[0];
        if (!selectedOption || !selectedOption.value) {
            // Kein Laser ausgewählt, nichts zu tun
            return;
        }

        // Arbeitsflächendimensionen vom Laser übernehmen
        const laserWidth = parseFloat(selectedOption.dataset.width || 0);
        const laserHeight = parseFloat(selectedOption.dataset.height || 0);

        if (laserWidth > 0 && laserHeight > 0) {
            // Werte in die entsprechenden Felder setzen
            if (this.hasWorkSurfaceWidthTarget) {
                this.workSurfaceWidthTarget.value = laserWidth;
            }
            if (this.hasWorkSurfaceHeightTarget) {
                this.workSurfaceHeightTarget.value = laserHeight;
            }

            // Preview aktualisieren
            this.updatePreview();
            
            // Maximale Spalten/Zeilen neu berechnen
            this.calculateAndUpdateMaxGrid();
            
            // Automatisch die maximalen Werte setzen
            if (this.hasMaxColumnsDisplayTarget && this.hasColumnsMaxTarget) {
                const maxColumns = parseInt(this.maxColumnsDisplayTarget.textContent || 0, 10);
                if (maxColumns > 0) {
                    this.columnsMaxTarget.value = maxColumns;
                }
            }
            
            if (this.hasMaxRowsDisplayTarget && this.hasRowsMaxTarget) {
                const maxRows = parseInt(this.maxRowsDisplayTarget.textContent || 0, 10);
                if (maxRows > 0) {
                    this.rowsMaxTarget.value = maxRows;
                }
            }
            
            // Preview nach dem Setzen der Werte nochmal aktualisieren
            this.updatePreview();
            this.updateProductCount();
        }
    }

    updatePreview() {
        const workSurfaceW = parseFloat(this.workSurfaceWidthTarget.value || 1);
        const workSurfaceH = parseFloat(this.workSurfaceHeightTarget.value || 1);
        const marginTop = parseFloat(this.startMarginTopTarget.value || 0);
        const marginLeft = parseFloat(this.startMarginLeftTarget.value || 0);
        const colMargin = parseFloat(this.columnMarginTarget.value || 0);
        const rowMargin = parseFloat(this.rowMarginTarget.value || 0);
        const columns = parseInt(this.columnsMaxTarget.value || 0, 10);
        const rows = parseInt(this.rowsMaxTarget.value || 0, 10);
        const orientation = this.orientationSelectTarget ? this.orientationSelectTarget.value : 'horizontal';

        // Responsive preview: always fill parent width, auto height
        this.maxPreviewWidthValue = this.previewTarget.offsetParent?.offsetWidth || 600;
        this.maxPreviewHeightValue = this.previewTarget.offsetParent?.offsetHeight || 400;

        const aspectRatio = workSurfaceW / workSurfaceH;
        let scaledWidth = this.maxPreviewWidthValue;
        let scaledHeight = scaledWidth / aspectRatio;
        if (scaledHeight > this.maxPreviewHeightValue) {
            scaledHeight = this.maxPreviewHeightValue;
            scaledWidth = scaledHeight * aspectRatio;
        }

        this.previewTarget.innerHTML = '';
        this.previewTarget.style.position = 'relative';
        this.previewTarget.style.width = '100%';
        this.previewTarget.style.height = 'auto';
        this.previewTarget.style.aspectRatio = aspectRatio || 1; // for modern browsers
        this.previewTarget.style.border = '1px solid #ccc';
        this.previewTarget.style.backgroundColor = '#fff';
        this.previewTarget.style.overflow = 'hidden';
        // fallback min-height
        this.previewTarget.style.minHeight = '120px';

        // Calculate percent scaling factors (mm to % of surface)
        const scaleX = 100 / workSurfaceW;
        const scaleY = 100 / workSurfaceH;

        if (this.productWidthValue <= 0 || this.productHeightValue <= 0) {
            this.previewTarget.innerHTML = `
            <div style="padding: 1rem; text-align: center;">
                <p>${window.Translations.grid.select_valid_product}</p>
            </div>
            `;
            return;
        }
        if (columns <= 0 || rows <= 0) {
            this.previewTarget.innerHTML = `
            <div style="padding: 1rem; text-align: center;">
                <p>${window.Translations.grid.enter_valid_columns_rows}</p>
            </div>
            `;
            return;
        }
        const totalCells = rows * columns;
        if (totalCells > 1000) {
            this.previewTarget.innerHTML = `
            <div style="padding: 1rem; text-align: center;">
                <p>${window.Translations.grid.too_many_cells}</p>
            </div>
            `;
            return;
        }

        let productW = this.productWidthValue;
        let productH = this.productHeightValue;
        if (orientation === 'vertical') {
            [productW, productH] = [productH, productW];
        }

        for (let rowIndex = 0; rowIndex < rows; rowIndex++) {
            for (let colIndex = 0; colIndex < columns; colIndex++) {
                const topPosMm = marginTop + rowIndex * (productH + rowMargin);
                const leftPosMm = marginLeft + colIndex * (productW + colMargin);

                const leftPosPercent = leftPosMm * scaleX;
                const topPosPercent = topPosMm * scaleY;
                const divWidthPercent = productW * scaleX;
                const divHeightPercent = productH * scaleY;

                const productDiv = document.createElement('div');
                productDiv.style.position = 'absolute';
                productDiv.style.left = leftPosPercent + '%';
                productDiv.style.top = topPosPercent + '%';
                productDiv.style.width = divWidthPercent + '%';
                productDiv.style.height = divHeightPercent + '%';
                productDiv.style.backgroundColor = 'rgb(229, 240, 255)';
                productDiv.style.border = '2px solid rgb(0, 79, 202)';
                productDiv.style.boxSizing = 'border-box';
                productDiv.style.display = 'flex';
                productDiv.style.alignItems = 'center';
                productDiv.style.justifyContent = 'center';
                productDiv.style.fontSize = '0.7rem';
                productDiv.style.color = '#000';
                this.previewTarget.appendChild(productDiv);
            }
        }

        // Update product count after preview update
        this.updateProductCount();
        
        // Update preview button state
        this.updatePreviewButtonState();
    }

    onProductSelectionChanged(event) {
        

        // Update product dimensions from the selected products
        if (event.detail.filterWidth > 0 && event.detail.filterHeight > 0) {
            this.productWidthValue = event.detail.filterWidth;
            this.productHeightValue = event.detail.filterHeight;
        }

        // Calculate and update max grid
        this.calculateAndUpdateMaxGrid();

        // Update preview
        this.updatePreview();
    }

    calculateAndUpdateMaxGrid() {
        if (this.productWidthValue <= 0 || this.productHeightValue <= 0) {
            // Clear max displays and set to 1
            if (this.hasMaxColumnsDisplayTarget) {
                this.maxColumnsDisplayTarget.textContent = '1';
            }
            if (this.hasMaxRowsDisplayTarget) {
                this.maxRowsDisplayTarget.textContent = '1';
            }
            
            // Clear start margin displays
            if (this.hasMaxStartMarginTopDisplayTarget) {
                this.maxStartMarginTopDisplayTarget.textContent = '-';
            }
            if (this.hasMaxStartMarginLeftDisplayTarget) {
                this.maxStartMarginLeftDisplayTarget.textContent = '-';
            }
        
            // Set current values to 1
            if (this.hasColumnsMaxTarget) {
                this.columnsMaxTarget.value = 1;
            }
            if (this.hasRowsMaxTarget) {
                this.rowsMaxTarget.value = 1;
            }
            return;
        }

        const workSurfaceW = parseFloat(this.workSurfaceWidthTarget.value || 0);
        const workSurfaceH = parseFloat(this.workSurfaceHeightTarget.value || 0);
        const marginTop = parseFloat(this.startMarginTopTarget.value || 0);
        const marginLeft = parseFloat(this.startMarginLeftTarget.value || 0);
        const colMargin = parseFloat(this.columnMarginTarget.value || 0);
        const rowMargin = parseFloat(this.rowMarginTarget.value || 0);
        const orientation = this.orientationSelectTarget ? this.orientationSelectTarget.value : 'horizontal';

        let productW = this.productWidthValue;
        let productH = this.productHeightValue;
        if (orientation === 'vertical') {
            [productW, productH] = [productH, productW];
        }

        // Sicherheitspuffer für präzise Berechnungen
        const safetyBuffer = 3.0; // 3mm Sicherheitspuffer

        // Berechne maximale Startabstände (mindestens 1 Produkt muss passen) - in mm
        const maxStartMarginLeftMm = Math.max(0, workSurfaceW - productW - safetyBuffer);
        const maxStartMarginTopMm = Math.max(0, workSurfaceH - productH - safetyBuffer);

        // Konvertiere für Anzeige in das aktuelle Unit-System
        const maxStartMarginLeftDisplay = this.convertToDisplayUnit(maxStartMarginLeftMm);
        const maxStartMarginTopDisplay = this.convertToDisplayUnit(maxStartMarginTopMm);

        // Update start margin displays (in der aktuellen Unit)
        if (this.hasMaxStartMarginTopDisplayTarget) {
            this.maxStartMarginTopDisplayTarget.textContent = Math.round(maxStartMarginTopDisplay * 10) / 10;
        }
        if (this.hasMaxStartMarginLeftDisplayTarget) {
            this.maxStartMarginLeftDisplayTarget.textContent = Math.round(maxStartMarginLeftDisplay * 10) / 10;
        }

        // Validiere und korrigiere aktuelle Startabstände
        // Berücksichtige das Unit-Converter-System
        if (this.hasStartMarginTopTarget) {
            this.setMaxValueForInput(this.startMarginTopTarget, maxStartMarginTopMm, maxStartMarginTopDisplay);
        }

        if (this.hasStartMarginLeftTarget) {
            this.setMaxValueForInput(this.startMarginLeftTarget, maxStartMarginLeftMm, maxStartMarginLeftDisplay);
        }

        // Calculate maximum columns - exakte Berechnung basierend auf der Vorschau-Logik
        let maxColumns = 1; // Mindestens 1 Spalte
        for (let testColumns = 1; testColumns <= 100; testColumns++) {
            // Position der letzten Spalte (Index = testColumns - 1)
            const lastColumnLeft = marginLeft + (testColumns - 1) * (productW + colMargin);
            const lastColumnRight = lastColumnLeft + productW;
            
            if (lastColumnRight + safetyBuffer <= workSurfaceW) {
                maxColumns = testColumns;
            } else {
                break;
            }
        }

        // Calculate maximum rows - exakte Berechnung basierend auf der Vorschau-Logik
        let maxRows = 1; // Mindestens 1 Zeile
        for (let testRows = 1; testRows <= 100; testRows++) {
            // Position der letzten Zeile (Index = testRows - 1)
            const lastRowTop = marginTop + (testRows - 1) * (productH + rowMargin);
            const lastRowBottom = lastRowTop + productH;
            
            if (lastRowBottom + safetyBuffer <= workSurfaceH) {
                maxRows = testRows;
            } else {
                break;
            }
        }

        // Begrenze die Gesamtanzahl auf 1000 Zellen (wie in updatePreview)
        const maxTotalCells = 1000;
        if (maxColumns * maxRows > maxTotalCells) {
            // Reduziere proportional, bevorzuge aber Spalten
            const ratio = Math.sqrt(maxTotalCells / (maxColumns * maxRows));
            maxColumns = Math.floor(maxColumns * ratio);
            maxRows = Math.floor(maxTotalCells / maxColumns);
        }

        // Update max displays
        if (this.hasMaxColumnsDisplayTarget) {
            this.maxColumnsDisplayTarget.textContent = maxColumns;
        }
        if (this.hasMaxRowsDisplayTarget) {
            this.maxRowsDisplayTarget.textContent = maxRows;
        }

        // Set max attributes on input fields to prevent exceeding limits
        if (this.hasColumnsMaxTarget) {
            this.columnsMaxTarget.setAttribute('max', maxColumns);
            // Auto-adjust if current value exceeds maximum
            const currentColumns = parseInt(this.columnsMaxTarget.value || 0, 10);
            if (currentColumns > maxColumns) {
                this.columnsMaxTarget.value = maxColumns;
            }
        }

        if (this.hasRowsMaxTarget) {
            this.rowsMaxTarget.setAttribute('max', maxRows);
            // Auto-adjust if current value exceeds maximum
            const currentRows = parseInt(this.rowsMaxTarget.value || 0, 10);
            if (currentRows > maxRows) {
                this.rowsMaxTarget.value = maxRows;
            }
        }
    }

    updateProductCount() {
        const columns = parseInt(this.columnsMaxTarget.value || 0, 10);
        const rows = parseInt(this.rowsMaxTarget.value || 0, 10);
        
        // Wenn keine gültigen Produktdimensionen vorhanden sind, setze auf 0
        if (this.productWidthValue === 0 || this.productHeightValue === 0) {
            if (this.hasProductCountTarget) {
                this.productCountTarget.textContent = '0';
            }
            return;
        }
        
        const totalProducts = columns * rows;
        if (this.hasProductCountTarget) {
            this.productCountTarget.textContent = totalProducts;
        }
    }

    // Test Orders functionality
    async createTestOrders(event) {
        event.preventDefault();

        if (!this.hasTestOrdersFormTarget || !this.hasTestOrdersButtonTarget) {
            return;
        }

        // Get confirmation message from translations
        const confirmMessage = window.Translations?.grid?.create_test_orders?.confirm ||
            'Möchten Sie 10 Testbestellungen für dieses Raster erstellen? Das Raster wird automatisch gespeichert.';

        if (!confirm(confirmMessage)) {
            return;
        }

        // Disable button and show loading state
        const originalText = this.testOrdersButtonTarget.textContent;
        this.testOrdersButtonTarget.disabled = true;
        this.testOrdersButtonTarget.textContent = window.Translations?.grid?.creating_test_orders || 'Erstelle Testbestellungen...';

        // Hide previous messages
        if (this.hasTestOrdersMessageTarget) {
            this.testOrdersMessageTarget.classList.add('hidden');
        }

        try {
            // Create FormData from form
            const formData = new FormData(this.testOrdersFormTarget);

            // Send AJAX request
            const response = await fetch(this.testOrdersFormTarget.action, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const data = await response.json();
            this.showTestOrdersMessage(data.success, data.message);

        } catch (error) {
            const errorMessage = window.Translations?.grid?.create_test_orders?.error ||
                'Ein Fehler ist aufgetreten. Bitte versuchen Sie es erneut.';
            this.showTestOrdersMessage(false, errorMessage);
        } finally {
            // Re-enable button
            this.testOrdersButtonTarget.disabled = false;
            this.testOrdersButtonTarget.textContent = originalText;
        }
    }

    showTestOrdersMessage(success, message) {
        if (!this.hasTestOrdersMessageTarget) {
            return;
        }

        const messageClass = success ?
            'bg-green-50 border border-green-200 text-green-800' :
            'bg-red-50 border border-red-200 text-red-800';

        const iconClass = success ? 'text-green-400' : 'text-red-400';

        const icon = success ?
            '<svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>' :
            '<svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" /></svg>';

        this.testOrdersMessageTarget.innerHTML = `
            <div class="p-4 rounded-md ${messageClass}">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <div class="${iconClass}">${icon}</div>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm font-medium">${message}</p>
                    </div>
                </div>
            </div>
        `;
        this.testOrdersMessageTarget.classList.remove('hidden');
    }

    // Aktualisiert den Status des Preview-Buttons basierend auf der Produktauswahl
    updatePreviewButtonState() {
        if (!this.hasPreviewButtonTarget) {
            return;
        }

        // Deaktiviere den Button, wenn keine gültigen Produktdimensionen vorhanden sind
        const hasValidProducts = this.productWidthValue > 0 && this.productHeightValue > 0;
        
        this.previewButtonTarget.disabled = !hasValidProducts;
    }

    // Auto-Save-Funktionalität: Speichert das Grid automatisch
    async autoSaveGrid() {
        if (!this.hasFormTarget) {
            return;
        }

        try {
            // Erstelle FormData vom Formular
            const formData = new FormData(this.formTarget);

            // Sende AJAX-Request
            const response = await fetch(this.formTarget.action, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (response.ok) {
                console.log('Grid automatisch gespeichert');
                
                // Optional: Kurze visuelle Bestätigung anzeigen
                this.showAutoSaveConfirmation();
            } else {
                console.error('Fehler beim automatischen Speichern des Grids');
            }

        } catch (error) {
            console.error('Fehler beim automatischen Speichern:', error);
        }
    }

    // Zeigt eine kurze visuelle Bestätigung für das Auto-Save
    showAutoSaveConfirmation() {
        // Erstelle eine temporäre Nachricht
        const message = document.createElement('div');
        message.className = 'fixed top-4 right-4 bg-green-500 text-white px-4 py-2 rounded-md shadow-lg z-50 transition-opacity duration-300';
        message.textContent = 'Grid automatisch gespeichert';
        
        document.body.appendChild(message);
        
        // Entferne die Nachricht nach 2 Sekunden
        setTimeout(() => {
            message.style.opacity = '0';
            setTimeout(() => {
                if (message.parentNode) {
                    message.parentNode.removeChild(message);
                }
            }, 300);
        }, 2000);
    }


}
