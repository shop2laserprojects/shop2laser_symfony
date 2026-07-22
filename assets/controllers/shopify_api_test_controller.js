import {Controller} from '@hotwired/stimulus';

/**
 * Shopify API Test Controller
 *
 * Handles the "Test Connection" functionality for Shopify API credentials
 */
export default class extends Controller {
    static targets = ['button', 'result', 'url', 'token'];
    static values = {
        testUrl: String,
        hasCredentials: Boolean,
        savedUrl: {type: String, default: ''}
    }

    connect() {
        // Beim Verbinden des Controllers, setze den Status zurück
        this.resultTarget.textContent = '';
        this.resultTarget.classList.remove('text-green-600', 'text-red-600');
    }

    async test(event) {
        event.preventDefault();
        this.startLoading();

        // URL aus dem Formular oder gespeichert
        let url = '';
        if (this.hasUrlTarget && this.urlTarget.value) {
            // Wenn eine URL im Eingabefeld steht, diese verwenden
            url = this.urlTarget.value;
        } else if (this.hasSavedUrlValue && this.savedUrlValue) {
            // Sonst gespeicherte URL aus data-Attribut verwenden
            url = this.savedUrlValue;
        } else {
            // Als Fallback die URL aus der Box auslesen
            const savedUrlBox = document.querySelector('.service-form-shopify .bg-green-50 .text-green-700');
            if (savedUrlBox) {
                const shopText = savedUrlBox.textContent;
                const match = shopText.match(/Shop:\s*([^\n]+)/);
                if (match && match[1]) {
                    url = match[1].trim();
                }
            }
        }

        // Token aus dem Eingabefeld holen (kann leer sein)
        let token = '';

        // Token aus dem Eingabefeld oder direkt über ID holen
        const tokenField = document.getElementById('shopify_token');
        if (tokenField) {
            token = tokenField.value || '';
        } else if (this.hasTokenTarget) {
            token = this.tokenTarget.value || '';
        }

        // Wenn immer noch keine URL vorhanden ist, können wir nicht fortfahren
        if (!url) {
            this.showResult(false, document.querySelector('[data-translation-key="profile.missing_credentials"]')?.textContent || 'Please enter your credentials');
            this.stopLoading();
            return;
        }

        try {
            // JSON-Payload für die Anfrage erstellen - nur URL und Token
            const payload = {
                url: url,
                token: token
            };

            const response = await fetch(this.testUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            });

            const data = await response.json();
            this.showResult(data.success, data.message);
        } catch (error) {
            this.showResult(false, document.querySelector('[data-translation-key="profile.connection_test_error"]')?.textContent || 'An error occurred while testing the connection.');
        } finally {
            this.stopLoading();
        }
    }

    startLoading() {
        this.buttonTarget.disabled = true;
        this.buttonTarget.innerHTML = `
            <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            ${document.querySelector('[data-translation-key="profile.testing_connection"]')?.textContent || 'Testing connection...'}
        `;
    }

    stopLoading() {
        this.buttonTarget.disabled = false;
        this.buttonTarget.innerHTML = `
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
            ${document.querySelector('[data-translation-key="profile.test_connection_button"]')?.textContent || 'Test Connection'}
        `;
    }

    showResult(success, message) {
        this.resultTarget.textContent = message;

        if (success) {
            this.resultTarget.classList.add('text-green-600');
            this.resultTarget.classList.remove('text-red-600');
        } else {
            this.resultTarget.classList.add('text-red-600');
            this.resultTarget.classList.remove('text-green-600');
        }
    }
}
