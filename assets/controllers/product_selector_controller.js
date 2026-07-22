import {Controller} from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        "modal",
        "searchInput",
        "productList",
        "selectedProducts",
        "hiddenInput",
        "selectButton",
        "pagination",
        "productCount"
    ];

    static values = {
        url: String,
        selectedIds: Array,
        filterWidth: Number,
        filterHeight: Number
    }

    connect() {
        

        // Initialize with empty array if no products are selected
        if (!this.hasSelectedIdsValue) {
            this.selectedIdsValue = [];
        }

        // Initialize filter dimensions if not set
        if (!this.hasFilterWidthValue) {
            this.filterWidthValue = 0;
        }
        if (!this.hasFilterHeightValue) {
            this.filterHeightValue = 0;
        }

        // Close modal when clicking outside
        document.addEventListener('click', this.closeModalOnClickOutside.bind(this));

        // Initialize the display of selected products and set filter if products are already selected
        this.updateSelectedProductsDisplay();
        this.initializeFilterFromSelectedProducts();
    }

    disconnect() {
        document.removeEventListener('click', this.closeModalOnClickOutside.bind(this));
    }

    closeModalOnClickOutside(event) {
        if (this.hasModalTarget && this.modalTarget.classList.contains('block')) {
            if (!this.modalTarget.contains(event.target) && !this.selectButtonTarget.contains(event.target)) {
                this.closeModal();
            }
        }
    }

    openModal() {
        
        if (this.hasModalTarget) {
            

            // Überprüfen, ob eine gültige URL vorhanden ist
            if (!this.urlValue) {
                alert('Fehler: Keine gültige URL für die Produktauswahl gefunden. Bitte speichern Sie das Grid zuerst.');
                return;
            }

            this.modalTarget.classList.remove('hidden');
            this.modalTarget.classList.add('block');

            // Load products when opening the modal
            this.loadProducts();

            // Focus on search input
            if (this.hasSearchInputTarget) {
                this.searchInputTarget.focus();
            }
        } else {
        }
    }

    closeModal() {
        if (this.hasModalTarget) {
            this.modalTarget.classList.remove('block');
            this.modalTarget.classList.add('hidden');
        }
    }

    loadProducts(page = 1) {
        const searchTerm = this.hasSearchInputTarget ? this.searchInputTarget.value : '';

        // Überprüfen, ob eine gültige URL vorhanden ist
        if (!this.urlValue) {
            if (this.hasProductListTarget) {
                this.productListTarget.innerHTML = '<div class="p-4 text-red-500">Fehler: Keine gültige URL für die Produktauswahl gefunden</div>';
            }
            return;
        }

        // Build URL with search parameters
        const url = new URL(this.urlValue, window.location.origin);
        url.searchParams.append('search', searchTerm);
        url.searchParams.append('page', page);

        // Add size filter if we have filter dimensions set
        if (this.hasFilterWidthValue && this.hasFilterHeightValue &&
            this.filterWidthValue > 0 && this.filterHeightValue > 0) {
            url.searchParams.append('filterWidth', this.filterWidthValue);
            url.searchParams.append('filterHeight', this.filterHeightValue);
        }

        fetch(url)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! Status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                this.renderProducts(data.products);
                this.renderPagination(data.pagination);
                this.updateProductCount(data.total);
            })
            .catch(error => {
                if (this.hasProductListTarget) {
                    this.productListTarget.innerHTML = `<div class="p-4 text-red-500">Fehler beim Laden der Produkte: ${error.message}</div>`;
                }
            });
    }

    renderProducts(products) {
        const isImperial = this.element.dataset.unitSystem === 'imperial';
        const formatDimension = (value) => {
            return isImperial ? (value / 25.4).toFixed(4) + ' in' : value + ' mm';
        };


        if (!this.hasProductListTarget) return;

        this.productListTarget.innerHTML = '';

        products.forEach(product => {
            const isSelected = this.selectedIdsValue.includes(product.id);

            const productElement = document.createElement('div');
            productElement.className = 'product-item p-3 border-b border-gray-200 flex items-center hover:bg-gray-50';
            productElement.dataset.productId = product.id;

            productElement.innerHTML = `
                <div class="flex-shrink-0 mr-3">
                    <input type="checkbox" class="h-5 w-5 rounded border-gray-300 text-red-600 focus:ring-red-500" 
                           ${isSelected ? 'checked' : ''}>
                </div>
                <div class="flex-grow">
                    <div class="font-medium">${product.name}</div>
                    <div class="text-sm text-gray-500">${formatDimension(product.width)} x ${formatDimension(product.height)}</div>
                </div>
            `;

            productElement.addEventListener('click', () => this.toggleProductSelection(product));

            this.productListTarget.appendChild(productElement);
        });
    }

    renderPagination(pagination) {
        if (!this.hasPaginationTarget) return;

        this.paginationTarget.innerHTML = '';

        if (pagination.totalPages <= 1) return;

        for (let i = 1; i <= pagination.totalPages; i++) {
            const pageButton = document.createElement('button');
            pageButton.type = 'button';
            pageButton.className = `px-3 py-1 mx-1 rounded ${pagination.currentPage === i ? 'bg-black text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300'}`;
            pageButton.textContent = i;
            pageButton.addEventListener('click', () => this.loadProducts(i));

            this.paginationTarget.appendChild(pageButton);
        }
    }

    updateProductCount(total) {
        if (this.hasProductCountTarget) {
            this.productCountTarget.textContent = total;
        }
    }

    search() {
        // Debounce search to avoid too many requests
        clearTimeout(this.searchTimeout);
        this.searchTimeout = setTimeout(() => {
            this.loadProducts(1); // Reset to first page when searching
        }, 300);
    }

    toggleProductSelection(product) {
        

        const index = this.selectedIdsValue.indexOf(product.id);

        if (index === -1) {
            // Check if this is the first product being selected
            if (this.selectedIdsValue.length === 0) {
                // Set size filter based on first selected product
                this.filterWidthValue = product.width;
                this.filterHeightValue = product.height;
                
            } else {
                // Check if product matches current filter
                if (product.width !== this.filterWidthValue || product.height !== this.filterHeightValue) {
                    alert(`Alle Produkte müssen die gleiche Größe haben. Aktuelle Filtergröße: ${this.filterWidthValue} x ${this.filterHeightValue} mm`);
                    return;
                }
            }

            // Add product to selection
            this.selectedIdsValue = [...this.selectedIdsValue, product.id];
            
        } else {
            // Remove product from selection
            const newSelection = [...this.selectedIdsValue];
            newSelection.splice(index, 1);
            this.selectedIdsValue = newSelection;
            

            // If no products are selected anymore, clear the size filter
            if (this.selectedIdsValue.length === 0) {
                this.filterWidthValue = 0;
                this.filterHeightValue = 0;
                
            }
        }

        // Update hidden input with selected product IDs
        if (this.hasHiddenInputTarget) {
            // Get the current selected options
            const select = this.hiddenInputTarget;

            // First, deselect all options
            for (let i = 0; i < select.options.length; i++) {
                select.options[i].selected = false;
            }

            // Then, select the options that match our selected IDs
            for (let i = 0; i < select.options.length; i++) {
                const option = select.options[i];
                if (this.selectedIdsValue.includes(option.value)) {
                    option.selected = true;
                }
            }

            // Trigger change event to notify Symfony forms
            const event = new CustomEvent('change', {
                bubbles: true,
                cancelable: true
            });
            select.dispatchEvent(event);
        } else {
        }

        // Refresh the product list to update checkboxes and apply size filter
        this.loadProducts();

        // Update the display of selected products
        this.updateSelectedProductsDisplay();

        // Notify grid controller about product selection change
        this.notifyGridController();
    }

    updateSelectedProductsDisplay() {
        

        if (!this.hasSelectedProductsTarget) {
            return;
        }

        if (this.selectedIdsValue.length === 0) {
            const noProductsText = document.querySelector('[data-translation-key="grid.product_selector.no_products_selected_display"]')?.textContent || 'No products selected';
            this.selectedProductsTarget.innerHTML = `<div class="text-gray-500 italic">${noProductsText}</div>`;
            return;
        }

        // Überprüfen, ob eine gültige URL vorhanden ist
        if (!this.urlValue) {
            const errorText = document.querySelector('[data-translation-key="grid.product_selector.error_loading_products"]')?.textContent || 'Error loading products';
            this.selectedProductsTarget.innerHTML = `<div class="text-red-500">${errorText}</div>`;
            return;
        }

        // Directly display selected products without fetching
        this.selectedProductsTarget.innerHTML = '';

        // Create a temporary display while fetching
        const loadingElement = document.createElement('div');
        loadingElement.className = 'text-gray-500 italic';
        const loadingText = document.querySelector('[data-translation-key="grid.product_selector.loading_selected_products"]')?.textContent || 'Loading selected products...';
        loadingElement.textContent = loadingText;
        this.selectedProductsTarget.appendChild(loadingElement);

        // Fetch selected products data
        const url = new URL(this.urlValue, window.location.origin);
        url.searchParams.append('ids', JSON.stringify(this.selectedIdsValue));

        fetch(url)
            .then(response => {
                
                if (!response.ok) {
                    throw new Error(`HTTP error! Status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                
                this.selectedProductsTarget.innerHTML = '';

                if (!data.products || data.products.length === 0) {
                    const noProductsFoundText = document.querySelector('[data-translation-key="grid.product_selector.no_products_found"]')?.textContent || 'No products found';
                    this.selectedProductsTarget.innerHTML = `<div class="text-gray-500 italic">${noProductsFoundText}</div>`;
                    return;
                }

                data.products.forEach(product => {
                    const productElement = document.createElement('div');
                    productElement.className = 'selected-product flex items-center justify-between p-2 mb-2 bg-gray-100 rounded';

                    productElement.innerHTML = `
                        <span>${product.name}</span>
                        <button type="button" class="text-red-500 hover:text-red-700" data-product-id="${product.id}">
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
                        </button>
                    `;

                    const removeButton = productElement.querySelector('button');
                    removeButton.addEventListener('click', () => this.removeProduct(product.id));

                    this.selectedProductsTarget.appendChild(productElement);
                });
            })
            .catch(error => {
                const errorText = document.querySelector('[data-translation-key="grid.product_selector.error_loading_products"]')?.textContent || 'Error loading products';
                this.selectedProductsTarget.innerHTML = `<div class="text-red-500">${errorText}: ${error.message}</div>`;
            });
    }

    removeProduct(productId) {
        

        const index = this.selectedIdsValue.indexOf(productId);

        if (index !== -1) {
            const newSelection = [...this.selectedIdsValue];
            newSelection.splice(index, 1);
            this.selectedIdsValue = newSelection;
            

            // If no products are selected anymore, clear the size filter
            if (this.selectedIdsValue.length === 0) {
                this.filterWidthValue = 0;
                this.filterHeightValue = 0;
            }

            // Update hidden input
            if (this.hasHiddenInputTarget) {
                // Get the current selected options
                const select = this.hiddenInputTarget;

                // First, deselect all options
                for (let i = 0; i < select.options.length; i++) {
                    select.options[i].selected = false;
                }

                // Then, select the options that match our selected IDs
                for (let i = 0; i < select.options.length; i++) {
                    const option = select.options[i];
                    if (this.selectedIdsValue.includes(option.value)) {
                        option.selected = true;
                    }
                }

                // Trigger change event to notify Symfony forms
                // Verwende ein CustomEvent statt Event, um zu verhindern, dass das Formular abgesendet wird
                const event = new CustomEvent('change', {
                    bubbles: true,
                    cancelable: true
                });
                select.dispatchEvent(event);
            } else {
            }

            // Update display
            this.updateSelectedProductsDisplay();

            // Refresh product list if modal is open
            if (this.hasModalTarget && this.modalTarget.classList.contains('block')) {
                this.loadProducts();
            }

            // Beide Events auslösen
            this.notifyGridController(); // Dies löst product-selection-changed aus

            // Und products-changed
            const event = new CustomEvent('products-changed', {
                bubbles: true,
                detail: {
                    action: 'remove',
                    productId,
                    filterWidth: this.filterWidthValue,
                    filterHeight: this.filterHeightValue
                }
            });
            window.dispatchEvent(event);
        }

        // Informiere den grid_controller über die Änderung
        const event = new CustomEvent('products-changed', {
            bubbles: true,
            detail: {
                action: 'remove',
                productId,
                filterWidth: this.filterWidthValue,
                filterHeight: this.filterHeightValue
            }
        });
        window.dispatchEvent(event);



    }

    confirmSelection() {
        

        // Close the modal
        this.closeModal();

        // Update the hidden input with the selected product IDs
        if (this.hasHiddenInputTarget) {
            // Get the current selected options
            const select = this.hiddenInputTarget;

            // First, deselect all options
            for (let i = 0; i < select.options.length; i++) {
                select.options[i].selected = false;
            }

            // Then, select the options that match our selected IDs
            for (let i = 0; i < select.options.length; i++) {
                const option = select.options[i];
                if (this.selectedIdsValue.includes(option.value)) {
                    option.selected = true;
                }
            }

            // Trigger change event to notify Symfony forms and other controllers
            // Verwende ein CustomEvent statt Event, um zu verhindern, dass das Formular abgesendet wird
            const event = new CustomEvent('change', {
                bubbles: true,
                cancelable: true
            });
            select.dispatchEvent(event);

            // Update the display of selected products
            this.updateSelectedProductsDisplay();

            // Don't submit the form directly, let the normal form handling take care of it
        } else {
        }
    }

    notifyGridController() {
        // Dispatch a custom event to notify the grid controller about product changes
        const event = new CustomEvent('product-selection-changed', {
            detail: {
                selectedIds: this.selectedIdsValue,
                filterWidth: this.filterWidthValue,
                filterHeight: this.filterHeightValue
            },
            bubbles: true
        });
        this.element.dispatchEvent(event);
    }

    initializeFilterFromSelectedProducts() {
        // If products are already selected but no filter is set, initialize filter from first selected product
        if (this.selectedIdsValue.length > 0 && this.filterWidthValue === 0 && this.filterHeightValue === 0) {
            

            // Get the first selected product's dimensions from the hidden select
            if (this.hasHiddenInputTarget) {
                const select = this.hiddenInputTarget;
                const firstSelectedOption = Array.from(select.selectedOptions)[0];

                if (firstSelectedOption) {
                    const width = parseFloat(firstSelectedOption.dataset.width || 0);
                    const height = parseFloat(firstSelectedOption.dataset.height || 0);

                    if (width > 0 && height > 0) {
                        this.filterWidthValue = width;
                        this.filterHeightValue = height;
                        

                        // Notify grid controller about the filter
                        this.notifyGridController();
                    }
                }
            }
        }
    }
}