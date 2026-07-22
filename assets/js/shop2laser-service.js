/**
 * Shop2Laser Service - Zentrale Klasse für Shop2Laser Protocol-Handler Funktionalität
 *
 * Diese Klasse kapselt die gemeinsame Logik für das Öffnen der Shop2Laser Desktop-Anwendung
 * und kann von verschiedenen Stimulus Controllern verwendet werden.
 */
export class Shop2LaserService {
    constructor() {
        this.translations = window.Translations?.shop2laser || this.getDefaultTranslations();
    }

    /**
     * Fallback-Übersetzungen falls window.Translations nicht verfügbar ist
     */
    getDefaultTranslations() {
        return {
            opening_app: 'Öffne Shop2Laser Anwendung...',
            data_sent: 'Daten wurden an Shop2Laser gesendet',
            app_not_installed_title: 'Shop2Laser nicht installiert',
            app_not_installed: 'Shop2Laser konnte nicht geöffnet werden.',
            please_install: 'Bitte installieren Sie die Shop2Laser Desktop-Anwendung.',
            installation_required: 'Installation erforderlich',
            contact_admin: 'Wenden Sie sich an Ihren Administrator für Unterstützung.',
            close: 'Schließen'
        };
    }

    /**
     * Öffnet eine Shop2Laser Protocol URL
     * @param {string} url - Die shop2laser:// URL
     * @param {Function} notificationCallback - Callback für Benachrichtigungen
     * @returns {Promise<void>}
     */
    async openProtocol(url, notificationCallback = null) {
        const notify = notificationCallback || ((message, type) => console.log(`${type}: ${message}`));

        // Show notification that we're opening the external application
        notify(this.translations.opening_app, 'info');

        // Method 1: Try using a hidden anchor click (most compatible)
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.style.display = 'none';
        document.body.appendChild(anchor);

        // Use setTimeout to detect if protocol handler worked
        let protocolHandlerWorked = false;

        // Set up blur detection - if window loses focus, protocol handler likely worked
        const handleBlur = () => {
            protocolHandlerWorked = true;
            window.removeEventListener('blur', handleBlur);
        };
        window.addEventListener('blur', handleBlur);

        try {
            // Click the anchor to trigger the protocol
            anchor.click();

            // Clean up
            setTimeout(() => {
                document.body.removeChild(anchor);
                window.removeEventListener('blur', handleBlur);

                if (protocolHandlerWorked) {
                    notify(this.translations.data_sent, 'success');
                } else {
                    // Fallback: Try window.location as second attempt
                    this.tryFallbackMethod(url, notify);
                }
            }, 1500);

        } catch (error) {
            console.error('Error opening shop2laser protocol:', error);
            document.body.removeChild(anchor);
            window.removeEventListener('blur', handleBlur);

            // Try fallback method
            this.tryFallbackMethod(url, notify);
        }
    }

    /**
     * Fallback-Methode wenn der erste Versuch fehlschlägt
     * @param {string} url - Die shop2laser:// URL
     * @param {Function} notificationCallback - Callback für Benachrichtigungen
     */
    tryFallbackMethod(url, notificationCallback) {
        // Method 2: Try window.location.href as fallback
        try {
            window.location.href = url;

            // If we're still here after a short delay, show help
            setTimeout(() => {
                this.showInstallDialog();
            }, 2000);
        } catch (error) {
            console.error('Fallback method also failed:', error);
            this.showInstallDialog();
        }
    }

    /**
     * Zeigt den Installations-Dialog für Shop2Laser an
     */
    showInstallDialog() {
        const t = this.translations;

        // Create modal overlay
        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4';

        // Create modal content
        const modal = document.createElement('div');
        modal.className = 'bg-white rounded-lg shadow-xl max-w-md w-full p-6';
        modal.innerHTML = `
            <div class="mb-4">
                <h3 class="text-lg font-semibold text-gray-900 mb-2">${t.app_not_installed_title}</h3>
                <p class="text-sm text-gray-600 mb-4">
                    ${t.app_not_installed}
                </p>
                <p class="text-sm text-gray-600 mb-4">
                    ${t.please_install}
                </p>
                <div class="bg-yellow-50 border border-yellow-200 rounded-md p-3 mb-4">
                    <p class="text-sm text-yellow-800">
                        <strong>${t.installation_required}</strong><br>
                        ${t.contact_admin}
                    </p>
                </div>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" 
                        onclick="this.closest('.fixed').remove()"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-md transition-colors">
                    ${t.close}
                </button>
            </div>
        `;

        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        // Close on overlay click
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) {
                overlay.remove();
            }
        });

        // Close on escape key
        const handleEscape = (e) => {
            if (e.key === 'Escape' && document.body.contains(overlay)) {
                overlay.remove();
                document.removeEventListener('keydown', handleEscape);
            }
        };
        document.addEventListener('keydown', handleEscape);
    }

    /**
     * Erstellt eine shop2laser://send URL für Tasks
     * @param {string} taskId - UUID der Task
     * @param {string|number} side - Seite (1, 2, all)
     * @returns {string}
     */
    createTaskUrl(taskId, side) {
        return `shop2laser://send?taskId=${taskId}&side=${side}`;
    }

    /**
     * Erstellt eine shop2laser://jig URL für Jigs
     * @param {string} gridId - UUID des Grids
     * @param {string} jigColor - Jig-Farbe
     * @param {string} numberingColor - Nummerierungs-Farbe
     * @param {string|number} fontSize - Schriftgröße
     * @returns {string}
     */
    createJigUrl(gridId, jigColor, numberingColor, fontSize) {
        return `shop2laser://jig?gridId=${gridId}&jigColor=${jigColor}&numberingColor=${numberingColor}&fontSize=${fontSize}`;
    }

    /**
     * Sendet eine Task an Shop2Laser
     * @param {string} taskId - UUID der Task
     * @param {string|number} side - Seite
     * @param {Function} notificationCallback - Callback für Benachrichtigungen
     * @returns {Promise<void>}
     */
    async sendTask(taskId, side, notificationCallback = null) {
        const url = this.createTaskUrl(taskId, side);
        await this.openProtocol(url, notificationCallback);
    }

    /**
     * Sendet ein Jig an Shop2Laser
     * @param {string} gridId - UUID des Grids
     * @param {string} jigColor - Jig-Farbe
     * @param {string} numberingColor - Nummerierungs-Farbe
     * @param {string|number} fontSize - Schriftgröße
     * @param {Function} notificationCallback - Callback für Benachrichtigungen
     * @returns {Promise<void>}
     */
    async sendJig(gridId, jigColor, numberingColor, fontSize, notificationCallback = null) {
        const url = this.createJigUrl(gridId, jigColor, numberingColor, fontSize);
        await this.openProtocol(url, notificationCallback);
    }

    /**
     * Allgemeine Notification-Methode
     * @param {string} message - Nachricht
     * @param {string} type - Typ (success, error, info, warning)
     * @returns {void}
     */
    static showNotification(message, type = 'info') {
        // Create notification element
        const notification = document.createElement('div');
        notification.className = `fixed top-4 right-4 z-50 p-4 rounded-md shadow-lg max-w-sm ${
            type === 'success' ? 'bg-green-500 text-white' :
                type === 'error' ? 'bg-red-500 text-white' :
                    type === 'warning' ? 'bg-yellow-500 text-white' :
                        'bg-blue-500 text-white'
        }`;
        notification.textContent = message;

        // Add to page
        document.body.appendChild(notification);

        // Remove after 3 seconds (or 10 seconds for warnings)
        const timeout = type === 'warning' ? 10000 : 3000;
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, timeout);
    }
}

// Singleton instance für globale Verwendung
export const shop2laserService = new Shop2LaserService();
