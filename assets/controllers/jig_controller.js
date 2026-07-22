import {Controller} from '@hotwired/stimulus';
import {Shop2LaserService} from '../js/shop2laser-service.js';

export default class extends Controller {
    static targets = ['colorInput', 'colorButton', 'productSelect', 'numberingColorInput', 'numberingColorButton', 'preview', 'form', 'sendToLaserButton']
    static values = {
        previewUrl: String,
        debounceDelay: {type: Number, default: 300},
        loadingProducts: String,
        selectGridAndProduct: String,
        loadingPreview: String,
        noPreviewAvailable: String,
        previewLoadError: String
    }

    connect() {
        // Initialize Shop2Laser service
        this.shop2laserService = new Shop2LaserService();

        // Initialize with first grid's products
        const firstGridId = document.querySelector('select[name="gridId"]').value;
        if (firstGridId) {
            this.fetchProducts(firstGridId);
        }

        // Initialize color selections - mark first button as selected for both color types
        this.initializeColorSelection();

        // Initialize debounced preview update
        this.debouncedUpdatePreview = this.debounce(this.updatePreview.bind(this), this.debounceDelayValue);

        // Initial preview update
        setTimeout(() => this.updatePreview(), 100);

        // Check laser type for initial grid
        if (firstGridId) {
            this.checkGridLaserType(firstGridId);
        }
    }

    initializeColorSelection() {
        // Initialize jig color selection (first button)
        if (this.colorButtonTargets.length > 0) {
            const firstColorButton = this.colorButtonTargets[0];
            firstColorButton.classList.remove('border-white');
            firstColorButton.classList.add('border-transparent');
            this.colorInputTarget.value = firstColorButton.dataset.color;
        }

        // Initialize numbering color selection (first button)
        if (this.numberingColorButtonTargets.length > 0) {
            const firstNumberingColorButton = this.numberingColorButtonTargets[3];
            firstNumberingColorButton.classList.remove('border-white');
            firstNumberingColorButton.classList.add('border-transparent');
            this.numberingColorInputTarget.value = firstNumberingColorButton.dataset.color;
        }
    }

    selectColor(event) {
        this.colorInputTarget.value = event.currentTarget.dataset.color;

        // Remove active class from all buttons
        this.colorButtonTargets.forEach(button => {
            button.classList.remove('border-transparent');
            button.classList.add('border-white');
        });

        // Add active class to selected button
        event.currentTarget.classList.remove('border-white');
        event.currentTarget.classList.add('border-transparent');

        // Update preview
        this.debouncedUpdatePreview();
    }

    selectNumberingColor(event) {
        this.numberingColorInputTarget.value = event.currentTarget.dataset.color;

        // Remove active class from all numbering color buttons
        this.numberingColorButtonTargets.forEach(button => {
            button.classList.remove('border-transparent');
            button.classList.add('border-white');
        });

        // Add active class to selected button
        event.currentTarget.classList.remove('border-white');
        event.currentTarget.classList.add('border-transparent');

        // Update preview
        this.debouncedUpdatePreview();
    }

    onGridChange(event) {
        const gridId = event.target.value;
        this.fetchProducts(gridId);
        this.checkGridLaserType(gridId);
    }

    async fetchProducts(gridId) {
        // Show loading state
        this.productSelectTarget.disabled = true;
        this.productSelectTarget.innerHTML = `<option value="">${this.loadingProductsValue}</option>`;

        try {
            const response = await fetch(`/jig/grid/${gridId}/products`);
            if (!response.ok) {
                throw new Error('Network error');
            }

            const data = await response.json();
            this.updateProductSelect(data.products);

            // Update laser button visibility based on laser type
            this.updateLaserButton(data.laserType);
        } catch (error) {
            // Fehlerbehandlung ohne Debug-Ausgabe
            this.productSelectTarget.innerHTML = `<option value="">${this.productSelectTarget.dataset.loadErrorText}</option>`;
            // Hide button on error
            this.updateLaserButton(null);
        } finally {
            this.productSelectTarget.disabled = false;
        }
    }

    updateProductSelect(products) {
        this.productSelectTarget.innerHTML = '';

        if (products.length === 0) {
            this.productSelectTarget.innerHTML = `<option value="">${this.productSelectTarget.dataset.noProductsText}</option>`;
            return;
        }

        products.forEach(product => {
            const option = document.createElement('option');
            option.value = product.uuid;
            option.textContent = product.name;
            this.productSelectTarget.appendChild(option);
        });

        // Update preview after products are loaded
        this.debouncedUpdatePreview();
    }

    // Event handlers for form changes
    onFormChange() {
        this.debouncedUpdatePreview();
    }

    onColorChange() {
        this.debouncedUpdatePreview();
    }

    onNumberingColorChange() {
        this.debouncedUpdatePreview();
    }

    limitLength(event) {
        const input = event.target;
        // Entferne alles außer Ziffern, Komma, Punkt
        input.value = input.value.replace(/[^0-9.,]/g, '');

        const maxLength = parseInt(input.dataset.maxLength, 10) || 2;
        const maxDecimals = parseInt(input.dataset.maxDecimals, 10) || 4;
        // Dynamische Regex für max Vorkommastellen + max Nachkommastellen
        const regex = new RegExp(`^(\\d{1,${maxLength}})([.,](\\d{0,${maxDecimals}}))?`);
        const match = input.value.match(regex);
        if (match) {
            input.value = match[1] + (match[2] || "");
        }
    }


    // Update preview with current form data
    async updatePreview() {
        if (!this.hasPreviewTarget) {
            return;
        }

        const formData = new FormData(this.formTarget);

        // Check if we have required data
        const gridId = formData.get('gridId');
        const productId = formData.get('productId');

        if (!gridId || !productId) {
            this.previewTarget.innerHTML = `<div class="flex items-center justify-center h-48 text-gray-500">${this.selectGridAndProductValue}</div>`;
            return;
        }

        // Show loading state
        this.previewTarget.innerHTML = `<div class="flex items-center justify-center h-48 text-gray-500">${this.loadingPreviewValue}</div>`;

        try {
            const response = await fetch(this.previewUrlValue, {
                method: 'POST',
                body: formData
            });

            if (response.ok && response.status !== 204) {
                const svgContent = await response.text();
                this.previewTarget.innerHTML = svgContent;
            } else {
                this.previewTarget.innerHTML = `<div class="flex items-center justify-center h-48 text-gray-500">${this.noPreviewAvailableValue}</div>`;
            }
        } catch (error) {
            this.previewTarget.innerHTML = `<div class="flex items-center justify-center h-48 text-red-500">${this.previewLoadErrorValue}</div>`;
        }
    }

    // Debounce utility function
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    // Send to Laser functionality using Shop2Laser Service
    async sendToLaser(event) {
        event.preventDefault();

        const formData = new FormData(this.formTarget);
        const gridId = formData.get('gridId');
        const jigColor = formData.get('jigColor');
        const numberingColor = formData.get('numberingColor');
        const fontSize = formData.get('fontSize');

        // Check if we have required data
        if (!gridId) {
            Shop2LaserService.showNotification(window.Translations?.jig?.please_select_grid || 'Bitte wählen Sie ein Grid aus.', 'error');
            return;
        }

        // Use the service to send jig to laser
        await this.shop2laserService.sendJig(
            gridId,
            jigColor,
            numberingColor,
            fontSize,
            (message, type) => Shop2LaserService.showNotification(message, type)
        );
    }

    // Update laser button visibility based on laser type
    updateLaserButton(laserType) {
        if (!this.hasSendToLaserButtonTarget) {
            return;
        }

        // Show button only for Epilog lasers
        if (laserType && laserType.toLowerCase() === 'epilog') {
            this.sendToLaserButtonTarget.style.display = 'block';
        } else {
            this.sendToLaserButtonTarget.style.display = 'none';
        }
    }

    // Check if the selected grid has an Epilog laser (legacy method - now uses updateLaserButton)
    async checkGridLaserType(gridId) {
        // This method is kept for compatibility but now just fetches products which will update the button
        if (gridId) {
            this.fetchProducts(gridId);
        }
    }
}
