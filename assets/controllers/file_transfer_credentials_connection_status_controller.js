import {Controller} from '@hotwired/stimulus';

/**
 * File Transfer Credentials Connection Status Controller
 *
 * Testet automatisch die Verbindung zu File Transfer beim Laden der Seite
 * und zeigt den Status an
 */
export default class extends Controller {
    static values = {
        testUrl: {type: String, default: ''}
    }

    static targets = ["statusBadge"];

    // Globale Variable für den Verbindungstest-Status
    static isTestingConnection = false;

    connect() {
        // Beim Verbinden des Controllers automatisch die Verbindung testen
        // Längere Verzögerung, um sicherzustellen, dass die Seite vollständig geladen ist
        setTimeout(() => {
            this.testConnection(null);
        }, 1000);
    }

    async testConnection(event) {
        if (!this.hasStatusBadgeTarget) return;

        // Verhindern, dass der Test mehrfach ausgeführt wird (global)
        if (this.constructor.isTestingConnection) {
            return;
        }
        this.constructor.isTestingConnection = true;

        try {
            // Credentials für den Test suchen
            const serverElement = document.querySelector('input[name="file_transfer_credential[server]"]');
            const usernameElement = document.querySelector('input[name="file_transfer_credential[username]"]');
            const passwordElement = document.querySelector('input[name="file_transfer_credential[password]"]');

            // Prüfen, ob die Felder existieren und Werte haben
            // Bei Passwort prüfen wir nur, ob das Feld existiert, da es auch versteckt sein kann
            if (!serverElement || !serverElement.value || !usernameElement || !usernameElement.value) {
                const notConfiguredText = document.querySelector('[data-translation-key="profile.connection_status.not_configured"]')?.textContent || 'Not configured';
                this.updateStatus(notConfiguredText, 'gray');
                this.constructor.isTestingConnection = false;
                return;
            }

            // Verbindung testen
            if (this.testUrlValue) {
                const testingText = document.querySelector('[data-translation-key="profile.connection_status.testing"]')?.textContent || 'Testing...';
                this.updateStatus(testingText, 'gray');

                // Debug-Modus aktivieren, wenn Shift-Taste gedrückt wird
                let url = this.testUrlValue;
                if (event && event.shiftKey) {
                    url = url + (url.includes('?') ? '&' : '?') + 'debug=true';
                    // Debug-Ausgabe entfernt
                }

                // Sammle die aktuellen Formularwerte
                const form = document.querySelector('form.credential-form');
                const formData = {};

                if (form) {
                    // Sammle die Werte aus dem Formular
                    formData.type = form.querySelector('select[name="file_transfer_credential[type]"]')?.value;
                    formData.server = form.querySelector('input[name="file_transfer_credential[server]"]')?.value;
                    formData.username = form.querySelector('input[name="file_transfer_credential[username]"]')?.value;
                    formData.password = form.querySelector('input[name="file_transfer_credential[password]"]')?.value;
                    formData.basePath = form.querySelector('input[name="file_transfer_credential[basePath]"]')?.value;
                }

                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Cache-Control': 'no-cache, no-store, must-revalidate',
                        'Pragma': 'no-cache',
                        'Expires': '0'
                    },
                    body: JSON.stringify(formData)
                });

                if (!response.ok) {
                    const serverErrorText = document.querySelector('[data-translation-key="profile.connection_status.server_error"]')?.textContent || 'Server error';
                    this.updateStatus(serverErrorText, 'red');
                    this.constructor.isTestingConnection = false;
                    return;
                }

                const data = await response.json();

                if (data.success) {
                    const connectedText = document.querySelector('[data-translation-key="profile.connection_status.connected"]')?.textContent || 'Connected';
                    this.updateStatus(connectedText, 'green', data.message);
                } else {
                    const connectionErrorText = document.querySelector('[data-translation-key="profile.connection_status.connection_error"]')?.textContent || 'Connection error';
                    this.updateStatus(connectionErrorText, 'red', data.message);
                }
                this.constructor.isTestingConnection = false;
            } else {
                const noTestUrlText = document.querySelector('[data-translation-key="profile.connection_status.no_test_url"]')?.textContent || 'No test URL';
                this.updateStatus(noTestUrlText, 'red');
                this.constructor.isTestingConnection = false;
            }
        } catch (error) {
            const testErrorText = document.querySelector('[data-translation-key="profile.connection_status.test_error"]')?.textContent || 'Test error';
            this.updateStatus(testErrorText, 'red');
            this.constructor.isTestingConnection = false;
        }
    }

    updateStatus(text, color, message = '') {
        // Farben aktualisieren
        this.statusBadgeTarget.textContent = text;
        this.statusBadgeTarget.classList.remove('bg-gray-200', 'text-gray-700', 'bg-green-200', 'text-green-700', 'bg-red-200', 'text-red-700');

        if (color === 'green') {
            this.statusBadgeTarget.classList.add('bg-green-200', 'text-green-700');
        } else if (color === 'red') {
            this.statusBadgeTarget.classList.add('bg-red-200', 'text-red-700');
        } else {
            this.statusBadgeTarget.classList.add('bg-gray-200', 'text-gray-700');
        }

        // Wenn eine Nachricht vorhanden ist, füge sie als Tooltip hinzu
        if (message) {
            this.statusBadgeTarget.setAttribute('title', message);
        } else {
            this.statusBadgeTarget.removeAttribute('title');
        }
    }
}
