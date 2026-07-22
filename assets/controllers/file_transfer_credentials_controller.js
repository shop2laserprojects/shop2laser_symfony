import {Controller} from '@hotwired/stimulus';

/**
 * File Transfer Credentials Controller
 *
 * This controller handles the dynamic form fields for file transfer credentials
 * and the connection testing functionality.
 */
export default class extends Controller {
    static targets = [
        "typeSelect",
        "dynamicFields",
        "testButton",
        "result"
    ];

    // Globale Variable für den Verbindungstest-Status
    static isTestingConnection = false;

    connect() {
        // Initialize the form fields based on the selected type
        if (this.hasTypeSelectTarget && this.typeSelectTarget.value) {
            this.updateFields();
        }

        // Add event listeners
        if (this.hasTypeSelectTarget) {
            this.typeSelectTarget.addEventListener('change', this.updateFields.bind(this));
        }

        // Wir verwenden data-action im HTML, daher brauchen wir keinen manuellen Event-Listener
        // für den Test-Button

        // Add submit event listener to the form
        const form = this.element.closest('form');
        if (form) {
            form.addEventListener('submit', this.handleSubmit.bind(this));
        }
    }

    /**
     * Handle form submission
     */
    handleSubmit(event) {
        // Check if a type is selected
        if (!this.typeSelectTarget.value) {
            event.preventDefault();
            const selectTypeText = document.querySelector('[data-translation-key="profile.connection_status.select_type"]')?.textContent || 'Please select a type.';
            alert(selectTypeText);
            return;
        }

        // Check if dynamic fields are present
        if (this.hasDynamicFieldsTarget && this.dynamicFieldsTarget.children.length === 0) {
            event.preventDefault();
            const waitForFieldsText = document.querySelector('[data-translation-key="profile.connection_status.wait_for_fields"]')?.textContent || 'Please wait until the fields are loaded.';
            alert(waitForFieldsText);

        }

        // Let Turbo handle the form submission
        // Do not prevent default here to allow Turbo to handle the form submission
    }

    /**
     * Update the visibility of fields based on the selected type
     */
    updateFields() {
        const selectedType = this.typeSelectTarget.value;
        if (!selectedType || !this.hasDynamicFieldsTarget) {
            // Keine Debug-Ausgabe mehr
            return;
        }

        // Keine Debug-Ausgabe mehr

        // All fields are already in the form, we just need to show/hide them
        // based on the selected type
        const allFields = this.dynamicFieldsTarget.querySelectorAll('.form-field');

        // Hide all fields first
        allFields.forEach(field => {
            field.style.display = 'none';
        });

        // Show fields for the selected type
        if (selectedType) {
            // Both FTPS and WebDAV use the same fields, so we show all fields
            allFields.forEach(field => {
                field.style.display = 'block';
            });
        }
    }

    /**
     * Test the connection using the current form values
     */
    testConnection(event) {
        event.preventDefault();

        // Verhindern, dass der Test mehrfach ausgeführt wird (global)
        if (this.constructor.isTestingConnection) {
            return;
        }
        this.constructor.isTestingConnection = true;

        let url = this.testButtonTarget.getAttribute('data-url');
        if (!url || url === '#') {
            const saveFirstText = document.querySelector('[data-translation-key="profile.connection_status.save_first"]')?.textContent || 'Please save the credentials first before testing the connection.';
            alert(saveFirstText);
            this.constructor.isTestingConnection = false;
            return;
        }

        // Debug-Modus aktivieren, wenn Shift-Taste gedrückt wird
        if (event.shiftKey) {
            url = url + (url.includes('?') ? '&' : '?') + 'debug=true';
            // Debug-Ausgabe entfernt
        }

        // Update button state
        this.testButtonTarget.disabled = true;

        // Speichern des ursprünglichen Button-Inhalts
        const originalContent = this.testButtonTarget.innerHTML;

        // Button während des Tests anpassen - behalte die volle Breite
        this.testButtonTarget.className = 'w-full text-center px-5 py-2.5 rounded-md bg-gray-600 text-white transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-600';
        const testingConnectionText = document.querySelector('[data-translation-key="profile.connection_status.testing_connection"]')?.textContent || 'Testing connection...';
        this.testButtonTarget.innerHTML = '<div class="flex items-center justify-center"><svg class="animate-spin -ml-1 mr-2 h-5 w-5 text-white flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg><span>' + testingConnectionText + '</span></div>';

        // Sammle die aktuellen Formularwerte
        const form = this.element.closest('form');
        const formData = {};

        if (form) {
            // Sammle die Werte aus dem Formular
            formData.type = form.querySelector('select[name="file_transfer_credential[type]"]')?.value;
            formData.server = form.querySelector('input[name="file_transfer_credential[server]"]')?.value;
            formData.username = form.querySelector('input[name="file_transfer_credential[username]"]')?.value;
            formData.password = form.querySelector('input[name="file_transfer_credential[password]"]')?.value;
            formData.basePath = form.querySelector('input[name="file_transfer_credential[basePath]"]')?.value;
        }

        // Make AJAX request to test the connection
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'Cache-Control': 'no-cache, no-store, must-revalidate',
                'Pragma': 'no-cache',
                'Expires': '0'
            },
            body: JSON.stringify(formData)
        })
            .then(response => {
                if (!response.ok) {
                    const serverErrorPrefix = document.querySelector('[data-translation-key="profile.connection_status.server_error_prefix"]')?.textContent || 'Server error: ';
                    throw new Error(serverErrorPrefix + response.status);
                }
                return response.json();
            })
            .then(data => {
                // Reset button state
                this.testButtonTarget.disabled = false;

                // Button-Farbe basierend auf dem Ergebnis anpassen
                if (data.success) {
                    // Erfolg: Grüner Button mit Häkchen
                    this.testButtonTarget.className = 'w-full text-center px-5 py-2.5 rounded-md bg-green-600 text-white transition-all duration-200 hover:bg-green-700 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-600';
                    this.testButtonTarget.innerHTML = '<div class="flex items-center justify-center"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg><span>' + (data.message || 'Verbindung erfolgreich') + '</span></div>';
                } else {
                    // Fehler: Roter Button mit X
                    this.testButtonTarget.className = 'w-full text-center px-5 py-2.5 rounded-md bg-red-600 text-white transition-all duration-200 hover:bg-red-700 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-600';
                    this.testButtonTarget.innerHTML = '<div class="flex items-center justify-center"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg><span>' + (data.message || 'Verbindung fehlgeschlagen') + '</span></div>';
                }

                this.constructor.isTestingConnection = false;

                // Aktualisiere auch den Verbindungsstatus-Badge, falls vorhanden
                const statusBadge = document.getElementById('file-transfer-connection-status');
                if (statusBadge) {
                    if (data.success) {
                        const connectedText = document.querySelector('[data-translation-key="profile.connection_status.connected"]')?.textContent || 'Connected';
                        statusBadge.textContent = connectedText;
                        statusBadge.classList.remove('bg-gray-200', 'text-gray-700', 'bg-red-200', 'text-red-700');
                        statusBadge.classList.add('bg-green-200', 'text-green-700');
                    } else {
                        const connectionErrorText = document.querySelector('[data-translation-key="profile.connection_status.connection_error"]')?.textContent || 'Connection error';
                        statusBadge.textContent = connectionErrorText;
                        statusBadge.classList.remove('bg-gray-200', 'text-gray-700', 'bg-green-200', 'text-green-700');
                        statusBadge.classList.add('bg-red-200', 'text-red-700');
                    }
                }

                // Nach 3 Sekunden zum ursprünglichen Zustand zurückkehren
                setTimeout(() => {
                    this.testButtonTarget.className = 'w-full text-center px-5 py-2.5 rounded-md bg-black text-white transition-all duration-200 hover:bg-neutral-800 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-black';
                    this.testButtonTarget.innerHTML = originalContent;
                }, 3000);
            })
            .catch(error => {
                const testConnectionErrorText = document.querySelector('[data-translation-key="profile.connection_status.test_connection_error"]')?.textContent || 'Error testing connection';

                // Reset button state
                this.testButtonTarget.disabled = false;

                // Fehler: Roter Button mit X
                this.testButtonTarget.className = 'w-full text-center px-5 py-2.5 rounded-md bg-red-600 text-white transition-all duration-200 hover:bg-red-700 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-600';
                this.testButtonTarget.innerHTML = '<div class="flex items-center justify-center"><svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg><span>' + error.message + '</span></div>';
                this.constructor.isTestingConnection = false;

                // Aktualisiere auch den Verbindungsstatus-Badge, falls vorhanden
                const statusBadge = document.getElementById('file-transfer-connection-status');
                if (statusBadge) {
                    const testErrorText = document.querySelector('[data-translation-key="profile.connection_status.test_error"]')?.textContent || 'Test error';
                    statusBadge.textContent = testErrorText;
                    statusBadge.classList.remove('bg-gray-200', 'text-gray-700', 'bg-green-200', 'text-green-700');
                    statusBadge.classList.add('bg-red-200', 'text-red-700');
                }

                // Nach 3 Sekunden zum ursprünglichen Zustand zurückkehren
                setTimeout(() => {
                    this.testButtonTarget.className = 'w-full text-center px-5 py-2.5 rounded-md bg-black text-white transition-all duration-200 hover:bg-neutral-800 hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-black';
                    this.testButtonTarget.innerHTML = originalContent;
                }, 3000);
            });
    }
}
