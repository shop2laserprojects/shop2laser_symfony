import {Controller} from "@hotwired/stimulus";

/**
 * Utility to measure how wide a text string is in mm, given font + fontSize in px.
 */
function measureTextWidthInMm(text, fontFamily, fontSizePx) {
    // 1) Create a hidden span
    const span = document.createElement("span");
    span.style.position = "absolute";
    span.style.visibility = "hidden";
    span.style.whiteSpace = "nowrap";
    span.style.fontFamily = fontFamily;
    span.style.fontSize = fontSizePx + "px";
    span.innerText = text || "";

    // 2) Append to body to measure
    document.body.appendChild(span);
    const widthPx = span.offsetWidth;

    // 3) Remove from DOM & convert from px to mm
    document.body.removeChild(span);
    return widthPx * 0.264583; // ~ 1px = 0.264583 mm
}

// Standard-Schriftname zentral definieren
const DEFAULT_FONT = "Go Noto Kurrent-Regular";

export default class extends Controller {
    // ---------------------------------------------------
    // Alignment Margin Translations
    // ---------------------------------------------------
    // Will be initialized in constructor
    translations = null;
    unitSystem = null;
    static targets = [
        // Modal
        "modalContainer", "modalTitle", "form",
        // Form fields Overview
        "productWidthField", "productHeightField",
        // Form fields
        "elementIdField", "typeButtonGroup",
        "typeField", "colorField", "widthField", "heightField",
        "distanceField", "alignmentField", "verticalAlignmentField", "topField", "fontSizeField",
        "fontField", "maxCharsField", "textField", "sideField", "imagePositionField",
        "customFontField", "slotNameField", "nameField", "paddingPercentField",
        // Display
        "tableBody", "previewContainer", "sideTabs",
        // Color picker
        "colorPickerDropdown", "colorPickerPreview", "colorPickerLabel",
        // Alignment margin label
        "alignmentMarginLabel"
    ];

    static values = {
        productId: String,
        baseUrl: String,
        productWidth: Number,
        productHeight: Number,
        initialElements: Array,
        colorMap: Object,
        sides: Number
    };

    elements = [];
    currentSide = 1;

    // ---------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------
    initialize() {
        // Only add event listeners if the targets exist (they might not in new.html.twig)
        if (this.hasTypeFieldTarget) {
            this.typeFieldTarget.addEventListener('change', (event) => {
                // Get currently selected value
                const selectedValue = event.target.options[event.target.selectedIndex].value;
                // or alternatively:
                // const selectedValue = event.target.value;  // this works too for select elements

                this.toggleDimensionFields();
                this.updatePreview();
            });
        }

        if (this.hasFontFieldTarget) {
            this.fontFieldTarget.addEventListener('change', () => {
                this.toggleCustomFontField();
            });
        }

        // Add event listener for sides field to update tabs
        if (this.hasSideFieldTarget) {
            this.sideFieldTarget.addEventListener('change', () => {
                this.updateSideTabs();
            });
        }

        // Neue Event-Listener für Margin-Validierung
        if (this.hasTopFieldTarget) {
            this.topFieldTarget.addEventListener('blur', () => {
                this.validateMarginTop();
            });
        }

        if (this.hasDistanceFieldTarget) {
            this.distanceFieldTarget.addEventListener('blur', () => {
                this.validateMarginLeft();
            });
        }

        if (this.hasWidthFieldTarget) {
            this.widthFieldTarget.addEventListener('input', () => {
                // Bestehender Event-Listener
                this.validateMarginLeft(); // Neue Zeile
            });
        }

        if (this.hasHeightFieldTarget) {
            this.heightFieldTarget.addEventListener('input', () => {
                // Bestehender Event-Listener
                this.validateMarginTop(); // Neue Zeile
            });
        }

        if (this.hasHeightFieldTarget) {
            this.heightFieldTarget.addEventListener('input', () => {
                this.validateMarginTop();
            });
        }

        if (this.hasWidthFieldTarget) {
            this.widthFieldTarget.addEventListener('input', () => {
                this.validateMarginLeft();
            });
        }

        if (this.hasTopFieldTarget) {
            this.topFieldTarget.addEventListener('input', () => {
                this.validateMarginTop();
            });
        }

        if (this.hasDistanceFieldTarget) {
            this.distanceFieldTarget.addEventListener('input', () => {
                this.validateMarginLeft();
            });
        }

    }


    // Neue Methode zum Behandeln der Button-Klicks
    handleTypeChange(event) {
        event.preventDefault();
        const button = event.currentTarget;
        const selectedType = button.dataset.type;

        // Update hidden input
        this.typeFieldTarget.value = selectedType;

        // Update button styles
        this.typeButtonGroupTarget.querySelectorAll('.type-button').forEach(btn => {
            if (btn === button) {
                switch(selectedType) {
                    case 'text':
                        btn.classList.add('bg-emerald-50', 'text-emerald-900', 'border-emerald-400');
                        btn.classList.remove('bg-white', 'text-gray-900');
                        break;
                    case 'image':
                        btn.classList.add('bg-fuchsia-50', 'text-fuchsia-900', 'border-fuchsia-400');
                        btn.classList.remove('bg-white', 'text-gray-900');
                        break;
                    case 'text_with_image':
                        btn.classList.add('bg-amber-50', 'text-amber-900', 'border-amber-400');
                        btn.classList.remove('bg-white', 'text-gray-900');
                        break;
                    case 'slot':
                        btn.classList.add('bg-blue-50', 'text-blue-900', 'border-blue-400');
                        btn.classList.remove('bg-white', 'text-gray-900');
                        break;
                    case 'amazon_svg':
                        btn.classList.add('bg-violet-50', 'text-violet-900', 'border-violet-400');
                        btn.classList.remove('bg-white', 'text-gray-900');
                        break;
                }
            } else {
                btn.classList.remove(
                    'bg-emerald-50', 'text-emerald-900', 'border-emerald-400',
                    'bg-fuchsia-50', 'text-fuchsia-900', 'border-fuchsia-400',
                    'bg-amber-50', 'text-amber-900', 'border-amber-400',
                    'bg-blue-50', 'text-blue-900', 'border-blue-400',
                    'bg-violet-50', 'text-violet-900', 'border-violet-400'
                );
                btn.classList.add('bg-white', 'text-gray-900');
            }
        });

        // Update name field when type changes (only if it contains a default name)
        if (this.hasNameFieldTarget && this.nameFieldTarget.value) {
            const currentName = this.nameFieldTarget.value;
            // Check if current name follows the default pattern
            const defaultPattern = /^(text|image|text_with_image|slot)_\d+_side_\d+$/;
            if (defaultPattern.test(currentName)) {
                // Generate new default name with the new type
                const newDefaultName = this.generateDefaultName(selectedType, this.currentSide);
                this.nameFieldTarget.value = newDefaultName;
            }
        }

        // Bestehende Logik für Type-Änderungen ausführen
        this.toggleDimensionFields();
        this.updatePreview();
    }



    validateMarginTop() {
        const elementHeight = parseFloat(this.heightFieldTarget.value) || 0;
        const productHeight = this.productHeightValue || 0;
        const currentTop = parseFloat(this.topFieldTarget.value) || 0;

        // Keine negativen Werte erlauben
        if (currentTop < 0) {
            this.topFieldTarget.value = 0;
            return;
        }

        // Elementhöhe darf nicht größer als Produkthöhe sein
        if (elementHeight > productHeight) {
            this.heightFieldTarget.value = productHeight;
            this.topFieldTarget.value = 0; // Reset margin wenn Element maximale Größe hat
            
            const message = this.getTranslatedMessage('element_height_limited', {
                value: this.formatValue(productHeight),
                unit: this.getDisplayUnit()
            });
            this.showNotification(message, 'info');
            return;
        }

        // Berechne maximalen erlaubten Margin-Top basierend auf Produkt- und Elementhöhe
        const maxMarginTop = Math.max(0, productHeight - elementHeight);

        // Wenn der aktuelle Margin-Top größer ist als erlaubt, korrigiere ihn
        if (currentTop > maxMarginTop) {
            this.topFieldTarget.value = maxMarginTop;

            const message = this.getTranslatedMessage('margin_top_limited', {
                value: this.formatValue(maxMarginTop),
                unit: this.getDisplayUnit()
            });
            this.showNotification(message, 'info');
        }
    }

    validateMarginLeft() {
        const elementWidth = parseFloat(this.widthFieldTarget.value) || 0;
        const productWidth = this.productWidthValue || 0;
        const currentLeft = parseFloat(this.distanceFieldTarget.value) || 0;

        // Keine negativen Werte erlauben
        if (currentLeft < 0) {
            this.distanceFieldTarget.value = 0;
            return;
        }

        // Elementbreite darf nicht größer als Produktbreite sein
        if (elementWidth > productWidth) {
            this.widthFieldTarget.value = productWidth;
            this.distanceFieldTarget.value = 0; // Reset margin wenn Element maximale Größe hat

            const message = this.getTranslatedMessage('element_width_limited', {
                value: this.formatValue(productWidth),
                unit: this.getDisplayUnit()
            });
            this.showNotification(message, 'info');
            return;
        }

        // Berechne maximalen erlaubten Margin-Left basierend auf Produkt- und Elementbreite
        const maxMarginLeft = Math.max(0, productWidth - elementWidth);

        // Wenn der aktuelle Margin-Left größer ist als erlaubt, korrigiere ihn
        if (currentLeft > maxMarginLeft) {
            this.distanceFieldTarget.value = maxMarginLeft;

            const message = this.getTranslatedMessage('margin_left_limited', {
                value: this.formatValue(maxMarginLeft),
                unit: this.getDisplayUnit()
            });
            this.showNotification(message, 'info');
        }
    }

    connect() {
        // 1) Initialize unit system from DOM
        this.unitSystem = this.getDisplayUnit();

        // 2) Initialize elements array
        if (this.hasInitialElementsValue) {
            this.elements = this.initialElementsValue;
        }

        // 3) Build a lookup of color => #hex
        this.colorLookup = this.hasColorMapValue ? this.colorMapValue : {};

        // 4) Set current side to 1 initially (don't change the sides dropdown value!)
        this.currentSide = 1;
        // DO NOT set sideFieldTarget.value here - that's the sides dropdown, not the current side

        // 5) Initialize tabs based on current sides value
        this.updateSideTabs();

        // 6) Render existing elements into table + preview
        this.refreshElements(this.elements);
        
        // Only call toggleDimensionFields if the required targets exist
        if (this.hasWidthFieldTarget && this.hasFontFieldTarget && this.hasTextFieldTarget) {
            this.toggleDimensionFields();
        }

        // 6) If color is blank, set an initial color
        if (this.hasColorFieldTarget) {
            this.maybeSetInitialColor();
        }

        // Standard-Font initial setzen, falls leer
        if (this.hasFontFieldTarget) {
            this.ensureDefaultFontSelection();
        }

        // 7) Force reflow hack for type <select> (occasionally needed)
        if (this.hasTypeFieldTarget) {
            this.typeFieldTarget.style.display = 'none';
            this.typeFieldTarget.offsetHeight;
            this.typeFieldTarget.style.display = '';
        }

        // 8) Sync color picker preview
        if (this.hasColorPickerPreviewTarget && this.hasColorFieldTarget && this.colorFieldTarget.value) {
            const colorValue = this.colorFieldTarget.value;
            this.colorPickerPreviewTarget.style.backgroundColor = this.colorLookup[colorValue] || "#000";
            // Try to find the button with this color value to get the full text
            const colorButton = this.element.querySelector(`[data-color-value="${colorValue}"]`);
            if (colorButton) {
                this.colorPickerLabelTarget.textContent = colorButton.textContent.trim();
            } else {
                this.colorPickerLabelTarget.textContent = colorValue;
            }
        }

        // 9) Initial SVG preview for main preview container
        this.generateSvgPreview();
    }

    // ---------------------------------------------------
    // Side Tab Management
    // ---------------------------------------------------
    updateSideTabs() {
        if (!this.hasSideTabsTarget || !this.hasSideFieldTarget) return;

        const newSidesCount = parseInt(this.sideFieldTarget.value) || 1;
        
        // Update the sidesValue to reflect the new count
        this.sidesValue = newSidesCount;
        
        // Clear existing tabs
        this.sideTabsTarget.innerHTML = '';
        
        // Only show tabs if there's more than one side
        if (newSidesCount > 1) {
            this.sideTabsTarget.parentElement.style.display = 'block';
            
            // Create new tabs
            for (let i = 1; i <= newSidesCount; i++) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'px-3 py-2 text-sm font-medium rounded-t-lg border-b-2 transition-colors duration-150';
                button.dataset.side = i;
                button.dataset.action = 'click->product-elements#switchSide';
                button.textContent = `#${i}`;
                
                // Set active state for current side or first tab
                if (i === this.currentSide || (this.currentSide > newSidesCount && i === 1)) {
                    button.classList.add('border-red-500', 'text-red-600');
                    button.classList.add('dark:text-red-500');
                    // Update current side if it's out of range
                    if (this.currentSide > newSidesCount) {
                        this.currentSide = 1;
                    }
                } else {
                    button.classList.add('border-transparent', 'text-gray-500', 'hover:text-gray-700');
                    button.classList.add('dark:text-gray-400', 'dark:hover:text-gray-300');
                }
                
                this.sideTabsTarget.appendChild(button);
            }
        } else {
            // Hide tabs container if only one side
            this.sideTabsTarget.parentElement.style.display = 'none';
            this.currentSide = 1;
        }
        
        // Refresh elements to show correct side
        this.refreshElements(this.elements);
    }

    // ---------------------------------------------------
    // Side Switching
    // ---------------------------------------------------
    switchSide(event) {
        event.preventDefault();
        const side = parseInt(event.currentTarget.dataset.side, 10);
        if (isNaN(side) || side < 1 || side > this.sidesValue) {
            return;
        }

        // Update current side (but don't change the sides dropdown!)
        this.currentSide = side;
        // DO NOT update sideFieldTarget.value here - that's the sides dropdown, not the current side

        // Update tab styling
        this.sideTabsTarget.querySelectorAll('button').forEach(button => {
            const buttonSide = parseInt(button.dataset.side, 10);
            if (buttonSide === this.currentSide) {
                button.classList.add('border-red-500', 'text-red-600');
                button.classList.remove('border-transparent', 'text-gray-500', 'hover:text-gray-700');
            } else {
                button.classList.remove('border-red-500', 'text-red-600');
                button.classList.add('border-transparent', 'text-gray-500', 'hover:text-gray-700');
            }
        });

        // Refresh table and preview
        this.refreshElements(this.elements);
        this.generateSvgPreview();
    }

    // ---------------------------------------------------
    // Color Utilities
    // ---------------------------------------------------
    toggleColorDropdown(event) {
        event.preventDefault();
        this.colorPickerDropdownTarget.classList.toggle('hidden');
    }

    selectColor(event) {
        event.preventDefault();
        const button = event.currentTarget;
        const colorValue = button.dataset.colorValue;
        // Get the full text from the button (e.g., "00 - black")
        const colorText = button.textContent.trim();
        this.setColorField(colorValue, colorText);
        this.updatePreview();
    }

    setColorField(colorValue, colorText = null) {
        this.colorFieldTarget.value = colorValue;
        this.colorPickerPreviewTarget.style.backgroundColor = this.colorLookup[colorValue] || "#000";
        // If colorText is provided, use it; otherwise just show the color value
        this.colorPickerLabelTarget.textContent = colorText || colorValue;
        this.colorPickerDropdownTarget.classList.add('hidden');
    }

    maybeSetInitialColor() {
        if (this.colorFieldTarget.value) return;

        // First try to find a button with data-initial-color="true"
        const initialColorButton = this.element.querySelector('[data-initial-color="true"]');
        if (initialColorButton) {
            const colorValue = initialColorButton.dataset.colorValue;
            const colorText = initialColorButton.textContent.trim();
            this.setColorField(colorValue, colorText);
            return;
        }

        // If no initial color button found, use the first available color
        const firstColorButton = this.element.querySelector('[data-color-value]');
        if (firstColorButton) {
            const colorValue = firstColorButton.dataset.colorValue;
            const colorText = firstColorButton.textContent.trim();
            this.setColorField(colorValue, colorText);
        }
    }

    // ---------------------------------------------------
    // Name Generation
    // ---------------------------------------------------
    generateDefaultName(type, side) {
        // Count existing elements of the same type on the same side
        const existingElements = this.elements.filter(element =>
            element.type === type && (element.side || 1) === side
        );

        // Find the next available number
        let counter = 1;
        let proposedName;

        do {
            proposedName = `${type}_${counter}_side_${side}`;
            counter++;
        } while (existingElements.some(element => element.name === proposedName));

        return proposedName;
    }

    // ---------------------------------------------------
    // Modal Show/Hide
    // ---------------------------------------------------
    openAddModal(event) {
        event.preventDefault();
        this.resetFormFields();
        // Don't change sideFieldTarget.value - that's the sides dropdown, not the current side

        // Generate and set default name
        if (this.hasNameFieldTarget) {
            const defaultType = "text";
            const defaultName = this.generateDefaultName(defaultType, this.currentSide);
            this.nameFieldTarget.value = defaultName;
        }

        // Get the translation template and replace the placeholder
        const addNewElementTemplate = document.querySelector('[data-translation-key="product_element.add_new_element"]')?.textContent || 'Add new element (Page %page%)';
        this.modalTitleTarget.textContent = addNewElementTemplate.replace('%page%', this.currentSide);

        this.modalContainerTarget.classList.remove("hidden");
    }

    openEditModal(event) {
        event.preventDefault();
        const elementJson = event.currentTarget.dataset.productElementsElementJson;
        const elementData = elementJson ? JSON.parse(elementJson) : {};

        this.populateFormFields(elementData);

        // Use translation for edit modal title
        const editElementTemplate = window.Translations?.product_elements?.edit_element || 'Edit element (Page %page%)';
        this.modalTitleTarget.textContent = editElementTemplate.replace('%page%', elementData.side || 1);

        this.modalContainerTarget.classList.remove("hidden");

        if (this.hasColorPickerPreviewTarget && this.colorFieldTarget.value) {
            const colorValue = this.colorFieldTarget.value;
            this.colorPickerPreviewTarget.style.backgroundColor = this.colorLookup[colorValue] || "#000";
            // Try to find the button with this color value to get the full text
            const colorButton = this.element.querySelector(`[data-color-value="${colorValue}"]`);
            if (colorButton) {
                this.colorPickerLabelTarget.textContent = colorButton.textContent.trim();
            } else {
                this.colorPickerLabelTarget.textContent = colorValue;
            }
        }
    }

    closeModal(event) {
        event.preventDefault();
        //this.resetFormFields();
        // Don't change sideFieldTarget.value - that's the sides dropdown, not the current side

        // Get the translation template and replace the placeholder
        const addNewElementTemplate = document.querySelector('[data-translation-key="product_element.add_new_element"]')?.textContent || 'Add new element (Page %page%)';
        this.modalTitleTarget.textContent = addNewElementTemplate.replace('%page%', this.currentSide);


        this.modalContainerTarget.classList.add("hidden");
    }

    // ---------------------------------------------------
    // CRUD (Create/Update/Delete)
    // ---------------------------------------------------
    submitElement(event) {
        event.preventDefault();
        const elementId = this.elementIdFieldTarget.value.trim();
        const jsonPayload = this.buildPayload();

        if (elementId) {
            this.updateElement(elementId, jsonPayload);
        } else {
            this.createElement(jsonPayload);
        }
    }

    createElement(jsonPayload) {
        const url = `/${this.baseUrlValue}/${this.productIdValue}/element`;
        this.sendRequest("POST", url, jsonPayload);
    }

    updateElement(elementId, jsonPayload) {
        const url = `/${this.baseUrlValue}/${this.productIdValue}/element/${elementId}`;
        this.sendRequest("POST", url, jsonPayload);
    }

    deleteElement(event) {
        event.preventDefault();
        const elementId = event.params.elementId;
        if (!elementId) {
            // Use translation for error message
            console.error(window.Translations?.product_elements?.no_element_id || 'Keine Element-ID zum Löschen angegeben');
            return;
        }

        // Get the delete confirmation message
        const deleteConfirmMessage = document.querySelector('[data-translation-key="product_element.delete_confirm"]')?.textContent || 'Are you sure you want to delete this element?';
        if (!confirm(deleteConfirmMessage)) return;

        const url = `/${this.baseUrlValue}/${this.productIdValue}/element/${elementId}`;
        this.sendRequest("DELETE", url);
    }

    // ---------------------------------------------------
    // Refresh the list + preview
    // ---------------------------------------------------
    refreshElements(updatedArray) {
        this.elements = updatedArray;

        // Keep a copy in a hidden field for other form posts
        const elementsField = document.querySelector('#product_elements');
        if (elementsField) {
            elementsField.value = JSON.stringify(this.elements);
        }

        // Only rebuild the table if tableBodyTarget exists (not in new.html.twig)
        if (this.hasTableBodyTarget) {
            // Rebuild the table
            this.tableBodyTarget.innerHTML = "";

            // Filter elements for current side
            const sideElements = this.elements.filter(element =>
                (element.side || 1) === this.currentSide
            );

            if (!sideElements?.length) {
                this.showNoElementsMessage();
                // Aktualisiere die Hauptvorschau auch wenn keine Elemente vorhanden sind
                return;
            }

            sideElements.forEach(element => {
                const row = this.createElementRow(element);
                this.tableBodyTarget.appendChild(row);
            });
        }
    }

    // ---------------------------------------------------
    // Form Utilities
    // ---------------------------------------------------
    buildPayload() {
        return this.getFormElement();
    }

    getFormElement() {
        const type = this.typeFieldTarget.value;
        const color = this.colorFieldTarget.value;
        const width = parseFloat(this.widthFieldTarget.value) || 0;
        const height = parseFloat(this.heightFieldTarget.value) || 0;
        const fontSizePx = parseFloat(this.fontSizeFieldTarget.value) || 12;

        // Verwende Sonderschrift wenn keine Standard-Font ausgewählt
        let font = this.fontFieldTarget.value;
        if (!font && this.hasCustomFontFieldTarget && this.customFontFieldTarget.value) {
            font = this.customFontFieldTarget.value.trim();
        }

        // NEU: Garantiert Standard-Schrift, wenn weiterhin leer
        font = font || DEFAULT_FONT;

        const maxChars = this.maxCharsFieldTarget.value;
        const text = this.textFieldTarget.value || "";
        const top = parseFloat(this.topFieldTarget.value) || 0;
        const alignment = this.alignmentFieldTarget.value || "left";
        const vertical_alignment = this.hasVerticalAlignmentFieldTarget ? (this.verticalAlignmentFieldTarget.value || "top") : "top";
        const border_distance = parseFloat(this.distanceFieldTarget.value) || 0;
        const side = this.currentSide;

        // Bild-Position für Text mit Bild
        let imagePosition = null;
        if (type === 'text_with_image' && this.hasImagePositionFieldTarget) {
            imagePosition = this.imagePositionFieldTarget.value;
        }

        // Slot-Name für Slots
        let slotName = null;
        if (type === 'slot' && this.hasSlotNameFieldTarget) {
            slotName = this.slotNameFieldTarget.value;
        }

        // Name field
        const name = this.hasNameFieldTarget ? (this.nameFieldTarget.value || "") : "";

        // Padding percent für Amazon SVG
        let paddingPercent = null;
        if (type === 'amazon_svg' && this.hasPaddingPercentFieldTarget) {
            paddingPercent = parseFloat(this.paddingPercentFieldTarget.value) || 0;
        }

        return {
            id: this.elementIdFieldTarget.value.trim() || null,
            type,
            color,
            width,
            height,
            top,
            font_size: fontSizePx,
            font,
            max_chars: maxChars,
            text,
            alignment,
            vertical_alignment,
            border_distance,
            side,
            image_position: imagePosition,
            slot_name: slotName,
            name: name,
            padding_percent: paddingPercent
        };
    }


    populateFormFields(data) {
        // Simple mapping from field target => element key
        const fields = {
            elementIdField: "id",
            typeField: "type",
            colorField: "color",
            widthField: "width",
            heightField: "height",
            topField: "top",
            fontSizeField: "font_size",
            maxCharsField: "max_chars",
            textField: "text"
            // Don't include sideField - that's the sides dropdown, not the element's side
        };


        // Update Button Group wenn Typ gesetzt wird
        if (data.type) {
            this.typeFieldTarget.value = data.type;
            const activeButton = this.typeButtonGroupTarget.querySelector(`[data-type="${data.type}"]`);
            if (activeButton) {
                activeButton.click();
            }
        }



        // Special handling for type field
        if (this.hasTypeFieldTarget) {

            if (this.typeFieldTarget.tagName !== 'SELECT' || !this.typeFieldTarget.options.length) {
                console.error('Select-Element ist nicht korrekt oder Optionen fehlen!', this.typeFieldTarget);
            }

            if (data.type) {
                this.typeFieldTarget.value = data.type;

                // If value didn't set, try to find and select the option
                if (!this.typeFieldTarget.value && this.typeFieldTarget.tagName === 'SELECT') {
                    const option = this.typeFieldTarget.querySelector(`option[value="${data.type}"]`);
                    if (option) {
                        option.selected = true;
                    }
                }
            }
        }


        // Set alignment & border distance
        this.alignmentFieldTarget.value = data.alignment || "left";
        if (this.hasVerticalAlignmentFieldTarget) {
            this.verticalAlignmentFieldTarget.value = data.vertical_alignment || "top";
        }
        this.distanceFieldTarget.value = data.border_distance || 0;

        // Set image position for text_with_image
        if (data.type === 'text_with_image' && this.hasImagePositionFieldTarget) {
            this.imagePositionFieldTarget.value = data.image_position || "right";
        }

        // Set slot name for slots
        if (data.type === 'slot' && this.hasSlotNameFieldTarget) {
            this.slotNameFieldTarget.value = data.slot_name || "";
        }

        // Set padding_percent for amazon_svg
        if (data.type === 'amazon_svg' && this.hasPaddingPercentFieldTarget) {
            this.paddingPercentFieldTarget.value = data.padding_percent ?? 0;
        }

        // Set name field - generate default name if empty
        if (this.hasNameFieldTarget) {
            if (data.name && data.name.trim() !== "") {
                this.nameFieldTarget.value = data.name;
            } else {
                // Generate default name if no name exists
                const elementType = data.type || "text";
                const elementSide = data.side || 1;
                const defaultName = this.generateDefaultName(elementType, elementSide);
                this.nameFieldTarget.value = defaultName;
            }
        }

        // Handle font field specially
        const fontValue = data.font || "";
        const availableFonts = Array.from(this.fontFieldTarget.options).map(opt => opt.value);

        if (fontValue && availableFonts.includes(fontValue)) {
            // Standard font - select it in dropdown
            this.fontFieldTarget.value = fontValue;
            if (this.hasCustomFontFieldTarget) this.customFontFieldTarget.value = "";
        } else if (fontValue) {
            // Custom font - set dropdown to empty and fill custom field
            this.fontFieldTarget.value = "";
            if (this.hasCustomFontFieldTarget) {
                this.customFontFieldTarget.value = fontValue;
            }
        } else {
            // Keine Font im Datensatz -> Standard setzen
            this.setDefaultFont();
        }




        // Fill in the other form fields
        Object.entries(fields).forEach(([target, key]) => {
            if (key !== 'font') {
                if (target === "typeField") {
                    setTimeout(() => {
                        const select = this[`${target}Target`];
                        if (select && select.options && select.options[Symbol.iterator]) {
                        } else {
                            console.warn('Select-Element ist nicht korrekt oder Optionen fehlen!', select);
                        }
                        select.value = data[key] || "";
                    }, 0);
                } else {
                    this[`${target}Target`].value = data[key] || "";
                }
            }
        });

        this.toggleDimensionFields();
    }

    resetFormFields() {
        const fields = [
            "elementIdField", "colorField", "distanceField",
            "widthField", "heightField", "topField",
            "fontSizeField", "fontField", "maxCharsField", "slotNameField"
        ];

        this.verticalAlignmentFieldTarget.value = 'top';
        this.alignmentFieldTarget.value = 'left';

        // Remove typeField from general reset
        fields.forEach(field => {
            this[`${field}Target`].value = "";
        });


        // Reset type button group
        const defaultType = "text";
        this.typeFieldTarget.value = defaultType;
        const defaultButton = this.typeButtonGroupTarget.querySelector(`[data-type="${defaultType}"]`);
        if (defaultButton) {
            defaultButton.click();
        }



        // Handle type field separately
        if (this.hasTypeFieldTarget && this.typeFieldTarget.tagName === 'SELECT') {
            // Set "text" as default value for type field
            this.typeFieldTarget.value = "text";

            // If value didn't set, try to find and select the option
            if (!this.typeFieldTarget.value) {
                const option = this.typeFieldTarget.querySelector('option[value="text"]');
                if (option) {
                    option.selected = true;
                }
            }
        } else {
            console.error('Type field is not a proper select element:', this.typeFieldTarget);
        }


        // Set default text using translation
        const defaultText = window.Translations?.product_elements?.default_text || 'Ihr Text hier';
        this.textFieldTarget.value = defaultText;

        // Reset custom font field
        if (this.hasCustomFontFieldTarget) {
            this.customFontFieldTarget.value = "";
        }

        // Don't change sideFieldTarget.value - that's the sides dropdown, not the current side

        // Set default color after clearing fields
        this.maybeSetInitialColor();

        if (this.hasFontFieldTarget) {
            this.setDefaultFont();
        }

        // Toggle custom font field visibility
        this.toggleCustomFontField();
    }

    // Stellt sicher, dass die Standard-Schrift im UI gesetzt ist
    ensureDefaultFontSelection() {
        if (!this.hasFontFieldTarget) return;

        const current = this.fontFieldTarget.value;
        const options = Array.from(this.fontFieldTarget.options).map(o => o.value);

        if (!current) {
            this.setDefaultFont();
        } else if (!options.includes(current) && this.hasCustomFontFieldTarget && !this.customFontFieldTarget.value) {
            // Falls im Dropdown unbekannt, im Custom-Feld übernehmen
            this.customFontFieldTarget.value = current;
        }

        this.toggleCustomFontField();
    }

    // Setzt DEFAULT_FONT – bevorzugt im Dropdown, sonst als Custom-Font
    setDefaultFont() {
        if (!this.hasFontFieldTarget) return;

        const options = Array.from(this.fontFieldTarget.options).map(o => o.value);
        if (options.includes(DEFAULT_FONT)) {
            this.fontFieldTarget.value = DEFAULT_FONT;
            if (this.hasCustomFontFieldTarget) this.customFontFieldTarget.value = "";
        } else {
            // Keine passende Option vorhanden -> ins Custom-Feld schreiben
            this.fontFieldTarget.value = "";
            if (this.hasCustomFontFieldTarget) this.customFontFieldTarget.value = DEFAULT_FONT;
        }
    }


    // Modifizieren Sie getCurrentTypeValue
    getCurrentTypeValue() {
        return this.typeFieldTarget.value;
    }


    toggleDimensionFields() {



        // Check if required elements exist (they might not in new.html.twig)
        if (!this.hasWidthFieldTarget || !this.hasFontFieldTarget || !this.hasTextFieldTarget) {
            return;
        }



        const dimensionsContainer = this.widthFieldTarget.closest('.grid');
        const imagePositionContainer = document.getElementById('imagePositionContainer');
        const fontContainer = this.fontFieldTarget.closest('.grid');
        const customFontContainer = document.getElementById('customFontContainer');
        const textContainer = this.textFieldTarget.closest('div');
        const maxCharsContainer = this.maxCharsFieldTarget.closest('div');
        const colorInfoIcon = document.getElementById('colorInfoIcon');
        const colorContainer = document.getElementById('colorContainer');
        const slotNameContainer = document.getElementById('slotNameContainer');
        const alignmentContainer = this.alignmentFieldTarget.closest('.grid');

        // Additional safety checks for DOM elements
        if (!dimensionsContainer || !fontContainer || !textContainer || !maxCharsContainer) {
            return;
        }



        const selectedType = this.getCurrentTypeValue();


        const isTextType = (this.typeFieldTarget.value === 'text');
        const isImageType = (this.typeFieldTarget.value === 'image');
        const isTextWithImageType = (this.typeFieldTarget.value === 'text_with_image');
        const isSlotType = (this.typeFieldTarget.value === 'slot');
        const isAmazonSvgType = (this.typeFieldTarget.value === 'amazon_svg');

        // Amazon SVG Padding Container
        const paddingPercentContainer = document.getElementById('paddingPercentContainer');


        // Dimensionsfelder werden immer angezeigt
        dimensionsContainer.style.display = 'grid';

        // Zeige/verstecke Font-Felder für Image-Typ, Slot-Typ, Amazon-SVG-Typ
        if (isImageType || isSlotType || isAmazonSvgType) {
            fontContainer.style.display = 'none';
            if (customFontContainer) customFontContainer.style.display = 'none';
            textContainer.style.display = 'none';
            maxCharsContainer.style.display = 'none';

            // Remove required attributes for hidden fields
            this.fontSizeFieldTarget.removeAttribute('required');
            this.textFieldTarget.removeAttribute('required');
        } else {
            fontContainer.style.display = 'grid';
            textContainer.style.display = 'block';
            maxCharsContainer.style.display = 'block';

            // Add required attributes back for visible fields
            this.fontSizeFieldTarget.setAttribute('required', 'required');
            this.textFieldTarget.setAttribute('required', 'required');

            // Toggle custom font field when opening modal
            this.toggleCustomFontField();
        }

        // Margins-Container (Abstand links + oben) ermitteln
        const marginsContainer = this.distanceFieldTarget.closest('.grid');

        // Amazon SVG: Skalierung + Name anzeigen
        if (isAmazonSvgType) {
            dimensionsContainer.style.display = 'grid'; // Breite/Höhe anzeigen
            if (marginsContainer) marginsContainer.style.display = 'grid'; // Position anzeigen
            if (alignmentContainer) alignmentContainer.style.display = 'grid'; // Ausrichtung anzeigen
            if (colorContainer) colorContainer.style.display = 'none';
            if (slotNameContainer) slotNameContainer.style.display = 'none';
            if (paddingPercentContainer) paddingPercentContainer.style.display = 'block';

            // Wenn keine Werte gesetzt sind, auf Produktdimensionen initialisieren
            const currentWidth = parseFloat(this.widthFieldTarget.value);
            const currentHeight = parseFloat(this.heightFieldTarget.value);

            if (!this.widthFieldTarget.value || isNaN(currentWidth) || currentWidth === 0) {
                this.widthFieldTarget.value = this.productWidthValue || 0;
            }
            if (!this.heightFieldTarget.value || isNaN(currentHeight) || currentHeight === 0) {
                this.heightFieldTarget.value = this.productHeightValue || 0;
            }
        } else {
            if (marginsContainer) marginsContainer.style.display = 'grid';
            if (paddingPercentContainer) paddingPercentContainer.style.display = 'none';
        }

        // Zeige/verstecke Color-Container und Slot-Name-Container
        if (colorContainer && slotNameContainer) {
            if (isSlotType) {
                // Für Slots: Verstecke Color-Container, zeige Slot-Name-Container
                colorContainer.style.display = 'none';
                slotNameContainer.style.display = 'block';

                // Remove required attribute from color field for slots
                this.colorFieldTarget.removeAttribute('required');

                // Add required attribute to slot name field
                if (this.hasSlotNameFieldTarget) {
                    this.slotNameFieldTarget.setAttribute('required', 'required');
                }
            } else {
                // Für andere Typen: Zeige Color-Container, verstecke Slot-Name-Container
                colorContainer.style.display = 'block';
                slotNameContainer.style.display = 'none';

                // Add required attribute back to color field
                this.colorFieldTarget.setAttribute('required', 'required');

                // Remove required attribute from slot name field
                if (this.hasSlotNameFieldTarget) {
                    this.slotNameFieldTarget.removeAttribute('required');
                }
            }
        }

        // Zeige/verstecke Ausrichtungsfelder für Slots
        if (alignmentContainer) {
            if (isSlotType || isAmazonSvgType) {
                // Für Slots und Amazon SVG: Verstecke Ausrichtungsfelder
                alignmentContainer.style.display = 'none';
            } else {
                // Für andere Typen: Zeige Ausrichtungsfelder
                alignmentContainer.style.display = 'grid';
            }
        }

        // Zeige/verstecke Bild-Positions-Feld
        if (isTextWithImageType) {
            imagePositionContainer.classList.remove('hidden');
        } else {
            imagePositionContainer.classList.add('hidden');
        }

        // Zeige/verstecke Info-Icon für Bild-Elemente
        if (colorInfoIcon) {
            if (isImageType || isTextWithImageType) {
                colorInfoIcon.classList.remove('hidden');
            } else {
                colorInfoIcon.classList.add('hidden');
            }
        }
    }

    toggleCustomFontField() {
        const customFontContainer = document.getElementById('customFontContainer');
        if (!customFontContainer) return;

        const selectedFont = this.fontFieldTarget.value;

        // Zeige das Freitextfeld, wenn keine Font ausgewählt ist (leerer Wert)
        if (selectedFont === '') {
            customFontContainer.classList.remove('hidden');
        } else {
            customFontContainer.classList.add('hidden');
            // Leere das custom font field wenn eine Standard-Font ausgewählt wird
            if (this.hasCustomFontFieldTarget) {
                this.customFontFieldTarget.value = '';
            }
        }
    }


    getCurrentTypeValue() {
        if (!this.hasTypeFieldTarget) {
            return null;
        }

        if (this.typeFieldTarget.tagName !== 'SELECT') {
            return null;
        }

        const selectedValue = this.typeFieldTarget.value;

        return selectedValue;
    }




    // ---------------------------------------------------
    // Network
    // ---------------------------------------------------
    async sendRequest(method, url, data = null) {
        try {
            const options = {
                method,
                headers: data ? {"Content-Type": "application/json"} : {},
                body: data ? JSON.stringify(data) : undefined
            };
            const response = await fetch(url, options);
            const result = await response.json();

            if (result.status === "ok") {
                this.refreshElements(result.elements);

                // Zeige Erfolgsmeldung basierend auf der HTTP-Methode
                let successMessage;
                if (method === "POST" && data && data.id) {
                    // Update
                    successMessage = window.Translations?.product_elements?.success_updated || 'Element erfolgreich aktualisiert!';
                } else if (method === "POST") {
                    // Create
                    successMessage = window.Translations?.product_elements?.success_created || 'Element erfolgreich erstellt!';
                } else if (method === "DELETE") {
                    // Delete
                    successMessage = window.Translations?.product_elements?.success_deleted || 'Element erfolgreich gelöscht!';
                }

                if (successMessage) {
                    this.showNotification(successMessage, 'success');
                }

                if (method !== "DELETE") {
                    this.closeModal(new Event("click"));
                }
            } else {
                const errorMessage = window.Translations?.product_elements?.error_general || 'Ein Fehler ist aufgetreten';
                this.showNotification(`${errorMessage}: ${result.message}`, 'error');
            }
            this.updatePreview();
        } catch (err) {
            const errorMessage = window.Translations?.product_elements?.error_request_failed || 'Die Anfrage ist fehlgeschlagen';
            this.showNotification(`${errorMessage}: ${err}`, 'error');
        }
    }

    // ---------------------------------------------------
    // Notification System
    // ---------------------------------------------------
    showNotification(message, type = 'info') {
        // Entferne vorhandene Notifications
        const existingNotifications = document.querySelectorAll('.product-element-notification');
        existingNotifications.forEach(notification => notification.remove());

        // Erstelle neue Notification
        const notification = document.createElement('div');
        notification.className = 'z-[10000] product-element-notification fixed top-3 right-4 z-50 max-w-sm p-3 rounded-lg shadow-lg transition-all duration-500 transform translate-x-full';

        // Setze Farben basierend auf dem Typ
        if (type === 'success') {
            notification.classList.add('bg-green-200', 'border', 'border-green-500');
        } else if (type === 'error') {
            notification.classList.add('bg-red-200', 'border', 'border-red-500');
        } else {
            notification.classList.add('bg-gray-200', 'border', 'border-gray-500');
        }

        // Füge Icon und Text hinzu
        notification.innerHTML = `
            <div class="flex items-center">
                <span class="flex-1">${message}</span>
            </div>
        `;

        // Füge zur Seite hinzu
        document.body.appendChild(notification);

        // Animiere das Einblenden
        setTimeout(() => {
            notification.classList.remove('translate-x-full');
        }, 100);

        // Automatisches Ausblenden nach 5 Sekunden
        setTimeout(() => {
            notification.classList.add('translate-x-full');
            setTimeout(() => {
                if (notification.parentElement) {
                    notification.remove();
                }
            }, 300);
        }, 5000);
    }

    // ---------------------------------------------------
    // Table Rendering
    // ---------------------------------------------------
    showNoElementsMessage() {
        const row = document.createElement("tr");

        // Get the translation template and replace the placeholder
        const noElementsTemplate = document.querySelector('[data-translation-key="product_element.no_elements_for_page"]')?.textContent || 'No elements for page %page%';
        const message = noElementsTemplate.replace('%page%', this.currentSide);

        row.innerHTML = `
            <td colspan="8" class="py-3 text-black">
                <h3 class="text-sm font-medium">${message}</h3>
            </td>
        `;
        this.tableBodyTarget.appendChild(row);
    }

    createElementRow(element) {
        const row = document.createElement("tr");
        row.classList.add("border-b");

        // Edit Button (First column)
        const editTd = this.createEditCell(element);

        // Type
        const typeTd = document.createElement("td");
        typeTd.className = "p-3";
        let badgeClass = "bg-amber-50 text-amber-900 border-2 border-amber-400";
        if (element.type === "text") badgeClass = "bg-emerald-50 text-emerald-900 border-2 border-emerald-400";
        else if (element.type === "image") badgeClass = "bg-fuchsia-50 text-fuchsia-900 border-2 border-fuchsia-400";
        else if (element.type === "slot") badgeClass = "bg-blue-50 text-blue-900 border-2 border-blue-400";
        else if (element.type === "amazon_svg") badgeClass = "bg-violet-50 text-violet-900 border-2 border-violet-400";

        // Get the translated type name
        const typeKey = `product_element_type.${element.type}`;
        const typeText = document.querySelector(`[data-translation-key="${typeKey}"]`)?.textContent || element.type;

        typeTd.innerHTML = `<span class="inline-flex items-center px-2.5 py-1 text-sm whitespace-nowrap font-medium ${badgeClass}">${typeText}</span>`;

        // Color
        const colorTd = document.createElement("td");
        colorTd.className = "p-3";
        if (element.type === "slot") {
            colorTd.innerHTML = "";
        } else {
            const colorHex = this.colorLookup[element.color] || element.color;
            colorTd.innerHTML = `<div class="flex items-center"><div class="w-4 h-4 rounded border border-gray-300 mr-2" style="background-color: ${colorHex};"></div><span>${element.color}</span></div>`;
        }

        // Dimensions
        const dimensionsTd = document.createElement("td");
        dimensionsTd.className = "p-3";
        const unit = this.tableBodyTarget.dataset.unit || "mm";
        const convert = (valueMm) => {
            return unit === "in"
                ? (valueMm * 0.0393701).toFixed(4)
                : valueMm;
        };

        const widthFormatted = convert(element.width || 0);
        const heightFormatted = convert(element.height || 0);

        dimensionsTd.textContent = `${widthFormatted}x${heightFormatted} ${unit}`;

        // Position
        const positionTd = document.createElement("td");
        positionTd.className = "p-3";

        const distance = element.border_distance || 0;
        const distanceFormatted = convert(distance);
        const topFormatted = convert(element.top || 0);

        if (element.type === 'slot') {
            // Für Slots: Nur Abstand und Oben anzeigen (keine Ausrichtung)
            positionTd.textContent = `Abstand: ${distanceFormatted}${unit}, Oben: ${topFormatted}${unit}`;
        } else {
            // Für andere Elemente: Ausrichtung, Abstand und Oben anzeigen
            // Use translation keys for alignment text
            const alignmentKey = `product_element.alignment_text_${element.alignment || 'left'}`;
            const alignment = document.querySelector(`[data-translation-key="${alignmentKey}"]`)?.textContent || alignmentKey;

            // Use translation for position info
            const positionTemplate = window.Translations?.product_elements?.position_info || 'Ausrichtung: %alignment%, Abstand: %distance%%unit%, Oben: %top%%unit%';
            positionTd.textContent = positionTemplate
                .replace('%alignment%', alignment)
                .replace('%distance%', distanceFormatted)
                .replace(/%unit%/g, unit)
                .replace('%top%', topFormatted);
        }

        // Typography
        const typographyTd = document.createElement("td");
        typographyTd.className = "p-3";
        if (element.type === "image" || element.type === "slot") {
            typographyTd.innerHTML = "";
        } else if (element.font) {
            typographyTd.innerHTML = `
                <span class="font-medium">${element.font}</span>
                <span class="text-gray-500">${element.font_size}</span>
            `;
        } else {
            typographyTd.textContent = "-";
        }

        // Delete Button (Last column)
        const deleteTd = this.createDeleteCell(element);

        // Add columns in the new order: Edit first, then content, Delete last
        row.appendChild(editTd);
        row.appendChild(typeTd);
        row.appendChild(colorTd);
        row.appendChild(dimensionsTd);
        row.appendChild(positionTd);
        row.appendChild(typographyTd);
        row.appendChild(deleteTd);

        return row;
    }


    createEditCell(element) {
        const td = document.createElement("td");
        td.classList.add("py-3", "whitespace-nowrap", "text-left", "text-sm", "font-medium");

        // Get translation for button tooltip
        const editText = document.querySelector('[data-translation-key="product_element.button_edit"]')?.textContent || 'Edit';

        // Edit Button with Pen Icon
        const editButton = document.createElement("button");
        editButton.classList.add("inline-flex", "items-center", "justify-center", "gap-2", "whitespace-nowrap", "text-sm", "font-medium", "transition-colors", "focus:outline-none", "focus:ring-2", "focus:ring-black-500", "focus:ring-offset-2", "disabled:pointer-events-none", "disabled:opacity-50", "border", "border-gray-300", "bg-white", "text-gray-800", "hover:bg-gray-100", "h-9", "rounded-md", "px-3");
        editButton.setAttribute("data-action", "click->product-elements#openEditModal");
        editButton.setAttribute("title", editText);
        editButton.dataset.productElementsElementJson = JSON.stringify(element);

        // Add pen icon
        editButton.innerHTML = `
            <svg id="Ebene_1" data-name="Ebene 1"
     class="h-5 w-5"
     xmlns="http://www.w3.org/2000/svg"
     viewBox="0 0 9.35 9.35"
     fill="none"
     stroke="currentColor"
     stroke-miterlimit="10"
     stroke-width="0.8">
  <path d="M8.5,4.82v3.2l-.48.48H1.33l-.48-.48V1.33l.48-.48h3.34"/>
  <path d="M8.23,2.67l-3.51,3.51h-1.54s0,0,0,0v-1.54s3.51-3.51,3.51-3.51h.65s.88.88.88.88v.65Z"/>
</svg>
        `;

        td.appendChild(editButton);
        return td;
    }

    createDeleteCell(element) {
        const td = document.createElement("td");
        td.classList.add("py-3", "whitespace-nowrap", "text-left", "text-sm", "font-medium");

        // Get translation for button tooltip
        const deleteText = document.querySelector('[data-translation-key="product_element.button_delete"]')?.textContent || 'Delete';

        // Delete Button with Trash Icon
        const deleteButton = document.createElement("button");
        deleteButton.classList.add("text-red-600", "hover:text-red-800", "focus:outline-none");
        deleteButton.setAttribute("data-action", "click->product-elements#deleteElement");
        deleteButton.setAttribute("title", deleteText);
        deleteButton.dataset.productElementsElementIdParam = element.id;

        // Add trash icon
        deleteButton.innerHTML = `
            <svg id="Ebene_1" data-name="Ebene 1"
     class="h-5 w-5"
     xmlns="http://www.w3.org/2000/svg"
     viewBox="0 0 9.35 9.35"
     fill="none"
     stroke="currentColor"
     stroke-miterlimit="10"
     stroke-width="0.8">
  <path d="M1.33.85h6.69l.48.48v6.69l-.48.48H1.33l-.48-.48V1.33l.48-.48Z"/>
  <g>
    <rect x="4.61" y="2.6" width=".13" height="4.15"
          transform="translate(-1.94 4.68) rotate(-45)"/>
    <rect x="4.61" y="2.6" width=".13" height="4.15"
          transform="translate(4.68 -1.94) rotate(45)"/>
  </g>
</svg>
        `;

        td.appendChild(deleteButton);
        return td;
    }

    createActionsCell(element) {
        const td = document.createElement("td");
        td.classList.add("pr-3", "py-3", "whitespace-nowrap", "text-left", "text-sm", "font-medium", "flex", "gap-2");

        // Get translations for button tooltips
        const editText = document.querySelector('[data-translation-key="product_element.button_edit"]')?.textContent || 'Edit';
        const deleteText = document.querySelector('[data-translation-key="product_element.button_delete"]')?.textContent || 'Delete';

        // Edit Button with Pen Icon (First position)
        const editButton = document.createElement("button");
        editButton.classList.add("inline-flex", "items-center", "justify-center", "gap-2", "whitespace-nowrap", "text-sm", "font-medium", "transition-colors", "focus:outline-none", "focus:ring-2", "focus:ring-black-500", "focus:ring-offset-2", "disabled:pointer-events-none", "disabled:opacity-50", "border", "border-gray-300", "bg-white", "text-gray-800", "hover:bg-gray-100", "h-9", "rounded-md", "px-3");
        editButton.setAttribute("data-action", "click->product-elements#openEditModal");
        editButton.setAttribute("title", editText);
        editButton.dataset.productElementsElementJson = JSON.stringify(element);

        // Add pen icon
        editButton.innerHTML = `
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-square-pen-icon lucide-square-pen">
                <path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                <path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a .5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/>
            </svg>
        `;

        // Delete Button with Trash Icon (Last position)
        const deleteButton = document.createElement("button");
        deleteButton.classList.add("text-red-600", "hover:text-red-800", "focus:outline-none");
        deleteButton.setAttribute("data-action", "click->product-elements#deleteElement");
        deleteButton.setAttribute("title", deleteText);
        deleteButton.dataset.productElementsElementIdParam = element.id;

        // Add trash icon
        deleteButton.innerHTML = `
            <svg id="Ebene_1" data-name="Ebene 1"
     class="h-5 w-5"
     xmlns="http://www.w3.org/2000/svg"
     viewBox="0 0 9.35 9.35"
     fill="none"
     stroke="currentColor"
     stroke-miterlimit="10"
     stroke-width="0.8">
  <path d="M1.33.85h6.69l.48.48v6.69l-.48.48H1.33l-.48-.48V1.33l.48-.48Z"/>
  <g>
    <rect x="4.61" y="2.6" width=".13" height="4.15"
          transform="translate(-1.94 4.68) rotate(-45)"/>
    <rect x="4.61" y="2.6" width=".13" height="4.15"
          transform="translate(4.68 -1.94) rotate(45)"/>
  </g>
</svg>
        `;

        // Add buttons in the correct order: Edit first, Delete last
        td.appendChild(editButton);
        td.appendChild(deleteButton);
        return td;
    }

    // ---------------------------------------------------
    // Preview Rendering
    // ---------------------------------------------------
    updatePreview() {
        this.toggleDimensionFields();
        // Verwende die SVG-basierte Vorschau für alle Updates
        this.generateSvgPreview();
    }

    async generateSvgPreview() {
        try {
            // Sammle alle Formular-Daten
            const formData = this.collectPreviewData();

            // Sende Request an Preview-Route
            const url = `/${this.baseUrlValue}/${this.productIdValue}/preview`;
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(formData)
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const svgContent = await response.text();

            // Zeige SVG in allen Preview-Containern an
            this.displaySvgPreview(svgContent);

        } catch (error) {
            console.error('Fehler beim Generieren der SVG-Vorschau:', error);
            this.showFallbackPreview();
        }
    }

    collectPreviewData() {
        // Basis-Produktdaten - IMMER die vollen Produktdimensionen verwenden
        let productWidth = this.productWidthValue || 300;
        let productHeight = this.productHeightValue || 200;

        // Update from form fields if they exist and have values
        if (this.hasProductWidthFieldTarget && this.productWidthFieldTarget.value) {
            productWidth = parseFloat(this.productWidthFieldTarget.value) || productWidth;
        }
        if (this.hasProductHeightFieldTarget && this.productHeightFieldTarget.value) {
            productHeight = parseFloat(this.productHeightFieldTarget.value) || productHeight;
        }

        const data = {
            width: productWidth,  // Immer die vollen Produktdimensionen
            height: productHeight, // Immer die vollen Produktdimensionen
            side: this.currentSide
        };

        // Wenn Modal offen ist, sammle aktuelle Element-Daten
        if (this.hasModalContainerTarget && !this.modalContainerTarget.classList.contains("hidden")) {
            const formElement = this.getFormElement();

            // Füge alle Element-Eigenschaften hinzu
            Object.keys(formElement).forEach(key => {
                data[key] = formElement[key];
            });

            // Element-Dimensionen separat übertragen (nicht als Produktdimensionen)
            data.elementWidth = formElement.width;
            data.elementHeight = formElement.height;
            data.border_distance = formElement.border_distance;
        }

        return data;
    }

    displaySvgPreview(svgContent) {
        // Berechne Preview-Größe
        let productWidthMm = this.productWidthValue || 300;
        let productHeightMm = this.productHeightValue || 200;

        if (this.hasProductWidthFieldTarget && this.productWidthFieldTarget.value) {
            productWidthMm = parseFloat(this.productWidthFieldTarget.value) || productWidthMm;
        }
        if (this.hasProductHeightFieldTarget && this.productHeightFieldTarget.value) {
            productHeightMm = parseFloat(this.productHeightFieldTarget.value) || productHeightMm;
        }

        const maxPreviewWidthPx = 400;
        const maxPreviewHeightPx = 300;

        let aspect = productWidthMm / productHeightMm;
        let finalWidthPx = maxPreviewWidthPx;
        let finalHeightPx = finalWidthPx / aspect;

        if (finalHeightPx > maxPreviewHeightPx) {
            finalHeightPx = maxPreviewHeightPx;
            finalWidthPx = finalHeightPx * aspect;
        }

        const minPreviewWidthPx = 100;
        if (finalWidthPx < minPreviewWidthPx) {
            const scaleUp = minPreviewWidthPx / finalWidthPx;
            finalWidthPx *= scaleUp;
            finalHeightPx *= scaleUp;
        }

        // Zeige SVG in allen Preview-Containern
        this.previewContainerTargets.forEach(container => {
            container.innerHTML = svgContent;
            container.style.position = "relative";
            container.style.width = finalWidthPx + "px";
            container.style.height = finalHeightPx + "px";

            // Skaliere das SVG auf die Preview-Größe
            const svgElement = container.querySelector('svg');
            if (svgElement) {
                svgElement.style.width = finalWidthPx + "px";
                svgElement.style.height = finalHeightPx + "px";
            }
        });
    }

    showFallbackPreview() {
        // Fallback: Zeige einfachen Platzhalter bei Fehlern
        //this.previewContainerTargets.forEach(container => {
        //container.innerHTML = '<div style="width: 100%; height: 100%; background: #f0f0f0; border: 1px solid #ccc; display: flex; align-items: center; justify-content: center; color: #666;">Vorschau nicht verfügbar</div>';
        //});
    }


    /**
     * Berechnet die optimale Schriftgröße, damit der Text in die verfügbare Breite passt
     * @param {string} text - Der zu messende Text
     * @param {string} fontFamily - Die Schriftart
     * @param {number} initialFontSize - Die gewünschte Schriftgröße
     * @param {number} availableWidthMm - Die verfügbare Breite in mm
     * @param {number} minFontSize - Die minimale Schriftgröße
     * @returns {number} Die optimale Schriftgröße
     */
    calculateOptimalFontSize(text, fontFamily, initialFontSize, availableWidthMm, minFontSize = 6) {
        if (!text || availableWidthMm <= 0) {
            return initialFontSize;
        }

        let fontSize = initialFontSize;
        let iterations = 0;
        const maxIterations = 50; // Verhindert Endlosschleifen

        // Schrittweise die Schriftgröße reduzieren, bis der Text passt
        while (fontSize > minFontSize && iterations < maxIterations) {
            const textWidthMm = measureTextWidthInMm(text, fontFamily, fontSize);

            // Wenn der Text passt, verwende diese Schriftgröße
            if (textWidthMm <= availableWidthMm) {
                break;
            }

            // Reduziere die Schriftgröße um 0.5px
            fontSize -= 0.5;
            iterations++;
        }

        // Stelle sicher, dass wir nicht unter die minimale Schriftgröße fallen
        return Math.max(fontSize, minFontSize);
    }

    // ---------------------------------------------------
    // Translation & Unit System Utilities
    // ---------------------------------------------------

    /**
     * Holt eine übersetzte Nachricht mit Platzhalter-Ersetzung
     * @param {string} key - Der Übersetzungsschlüssel
     * @param {Object} replacements - Objekt mit Platzhalter-Ersetzungen
     * @returns {string} Die übersetzte und formatierte Nachricht
     */
    getTranslatedMessage(key, replacements = {}) {
        const template = window.Translations?.product_elements?.[key] || key;
        let message = template;

        // Ersetze Platzhalter
        Object.keys(replacements).forEach(placeholder => {
            const pattern = new RegExp(`%${placeholder}%`, 'g');
            message = message.replace(pattern, replacements[placeholder]);
        });

        return message;
    }

    /**
     * Formatiert einen Wert basierend auf dem Einheitensystem
     * @param {number} valueMm - Wert in Millimetern
     * @returns {string} Formatierter Wert
     */
    formatValue(valueMm) {
        const unit = this.getDisplayUnit();
        if (unit === 'in') {
            return (valueMm * 0.0393701).toFixed(4);
        }
        return valueMm.toString();
    }

    /**
     * Ermittelt die anzuzeigende Einheit basierend auf dem Einheitensystem
     * @returns {string} Die Einheit ('mm' oder 'in')
     */
    getDisplayUnit() {
        // Versuche die Einheit aus dem DOM zu lesen
        if (this.hasTableBodyTarget && this.tableBodyTarget.dataset.unit) {
            return this.tableBodyTarget.dataset.unit;
        }

        // Fallback zu metrischem System
        return 'mm';
    }
}
