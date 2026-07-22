import {Controller} from '@hotwired/stimulus';

/**
 * Shopify Connection Status Controller
 *
 * Testet automatisch die Verbindung zu Shopify beim Laden der Seite
 * und zeigt den Status an
 */
export default class extends Controller {
    static values = {
        testUrl: {type: String, default: '/api-credentials/test-shopify-connection'}
    }

    connect() {
        // Beim Verbinden des Controllers automatisch die Verbindung testen
        // Längere Verzögerung, um sicherzustellen, dass die Seite vollständig geladen ist
        setTimeout(() => {
            this.testConnection();
        }, 1000);
    }

    async testConnection() {
        const statusElement = document.getElementById('shopify-connection-status');
        if (!statusElement) return;

        try {
            // Credentials für den Test suchen
            const shopifyUrlElement = document.getElementById('shopify_url');
            let url = '';

            if (shopifyUrlElement && shopifyUrlElement.value) {
                url = shopifyUrlElement.value;
            } else {
                // Versuche, die URL aus dem Info-Box zu extrahieren
                const infoBox = document.querySelector('.service-form-shopify .bg-green-50 .text-green-700');
                if (infoBox) {
                    const shopText = infoBox.textContent;
                    const match = shopText.match(/Shop:\s*([^\n]+)/);
                    if (match && match[1]) {
                        url = match[1].trim();
                    }
                }
            }

            if (!url) {
                const notConfiguredText = document.querySelector('[data-translation-key="profile.connection_status.not_configured"]')?.textContent || 'Not configured';
                this.updateStatus(statusElement, notConfiguredText, 'gray');
                return;
            }

            // Verbindung testen
            const response = await fetch(this.testUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    url: url,
                    token: '' // Leerer Token, damit der gespeicherte verwendet wird
                })
            });

            const data = await response.json();

            if (data.success) {
                const connectedText = document.querySelector('[data-translation-key="profile.connection_status.connected"]')?.textContent || 'Connected';
                this.updateStatus(statusElement, connectedText, 'green');
            } else {
                const connectionErrorText = document.querySelector('[data-translation-key="profile.connection_status.connection_error"]')?.textContent || 'Connection error';
                this.updateStatus(statusElement, connectionErrorText, 'red');
            }
        } catch (error) {
            const testErrorText = document.querySelector('[data-translation-key="profile.connection_status.test_error"]')?.textContent || 'Test error';
            this.updateStatus(statusElement, testErrorText, 'red');
        }
    }

    updateStatus(element, text, color) {
        element.textContent = text;

        // Farben aktualisieren
        element.classList.remove('bg-gray-200', 'text-gray-700', 'bg-green-200', 'text-green-700', 'bg-red-200', 'text-red-700');

        if (color === 'green') {
            element.classList.add('bg-green-200', 'text-green-700');
        } else if (color === 'red') {
            element.classList.add('bg-red-200', 'text-red-700');
        } else {
            element.classList.add('bg-gray-200', 'text-gray-700');
        }
    }
}
