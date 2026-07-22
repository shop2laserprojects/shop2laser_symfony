import {Controller} from "@hotwired/stimulus";
import {Shop2LaserService} from '../js/shop2laser-service.js';

export default class extends Controller {
    static targets = ["dropdown"];

    async downloadPreview(event) {
        event.preventDefault();
        const link = event.currentTarget;
        const taskUuid = link.dataset.taskUuid;

        await this.handleDownload(link, `/task/${taskUuid}/download/1?preview=true`, false);
    }

    async downloadAll(event) {
        event.preventDefault();
        const link = event.currentTarget;
        const taskUuid = link.dataset.taskUuid;

        await this.handleDownload(link, `/task/${taskUuid}/download-all`, true);
    }

    async downloadDocketPdf(event) {
        event.preventDefault();
        const link = event.currentTarget;
        const taskUuid = link.dataset.taskUuid;

        await this.handleDownload(link, `/task/${taskUuid}/downloadDocketPdf`, false);
    }

    // Send to Laser functionality using Shop2Laser Service
    async sendToLaser(event) {
        event.preventDefault();
        const link = event.currentTarget;
        const taskUuid = link.dataset.taskUuid;
        const side = link.dataset.side || '1';

        // Use the service to send task to laser
        await this.shop2laserService.sendTask(
            taskUuid,
            side,
            (message, type) => this.showNotification(message, type)
        );
    }

// Passe nur die Fehlerbehandlung in handleDownload an:
    async handleDownload(link, url, shouldUpdateStatus) {
        const originalText = link.textContent;
        const originalClasses = link.className;

        try {
            // Loading-UI
            link.textContent = window.Translations.shop2laser.download_loading;
            link.classList.add('opacity-50', 'pointer-events-none');

            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/octet-stream, application/json;q=0.9, */*;q=0.1'
                }
            });

            if (!response.ok) {
                // Verbesserte Fehlerdetails
                const ct = response.headers.get('Content-Type') || '';
                let details = '';
                try {
                    if (ct.includes('application/json')) {
                        const data = await response.json();
                        details = data.message || data.error || '';
                    } else {
                        const text = await response.text();
                        details = (text || '').slice(0, 500);
                    }
                } catch (_) {
                    // Ignorieren – wir zeigen zumindest den Status
                }

                // 4xx: eher Nutzer-/Eingabe-Fehler mit besserer, leiserer Meldung
                if (response.status >= 400 && response.status < 500) {
                    throw new Error(details || `${window.Translations.shop2laser.client_error} (${response.status})`);
                }

                // 5xx: Serverfehler
                throw new Error(details || `${window.Translations.shop2laser.server_error} (${response.status})`);
            }

            // Dateiname lesen
            const contentDisposition = response.headers.get('Content-Disposition');
            let filename = 'download';
            if (contentDisposition) {
                // Unterstützung für filename* (RFC 5987) und fallback filename
                const matchStar = contentDisposition.match(/filename\*=UTF-8''([^;\r\n]+)/i);
                const match = contentDisposition.match(/filename=(?:["'])([^"']+)(?:["'])/i);
                if (matchStar) {
                    filename = decodeURIComponent(matchStar[1]);
                } else if (match) {
                    filename = match[1];
                }
            }

            // Blob laden und speichern
            const blob = await response.blob();
            const downloadUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = downloadUrl;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(downloadUrl);

            if (shouldUpdateStatus) {
                this.updateTaskStatusDisplay(link.dataset.taskUuid);
            }

            this.showNotification(window.Translations.shop2laser.download_success, 'success');

        } catch (error) {
            console.error('Download error:', error);
            this.showNotification(window.Translations.shop2laser.download_error + ': ' + (error?.message || window.Translations.shop2laser.unknown_error), 'error');
        } finally {
            link.textContent = originalText;
            link.className = originalClasses;
        }
    }


    updateTaskStatusDisplay(taskUuid) {
        // Find and update status display in the table
        const statusCell = document.querySelector(`tr[data-task-uuid="${taskUuid}"] .task-status`);
        if (statusCell) {
            statusCell.className = 'inline-flex items-center rounded-md border border-green-600 bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-green-600/20 ring-inset text-nowrap';
            statusCell.textContent = window.Translations.shop2laser.status_processed;
        }
    }

    showNotification(message, type = 'info') {
        // Create notification element
        const notification = document.createElement('div');
        notification.className = `fixed top-4 right-4 z-50 p-4 rounded-md shadow-lg max-w-sm ${
            type === 'success' ? 'bg-green-500 text-white' :
                type === 'error' ? 'bg-red-500 text-white' :
                    'bg-blue-500 text-white'
        }`;
        notification.textContent = message;

        // Add to page
        document.body.appendChild(notification);

        // Remove after 3 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 3000);
    }

    toggleDropdown(event) {
        // Identify the specific dropdown for this task
        const taskId = event.currentTarget.dataset.taskId;
        const dropdown = this.dropdownTargets.find(
            (el) => el.dataset.taskId === taskId
        );
        if (dropdown) {
            // Toggle .hidden for that dropdown only
            dropdown.classList.toggle("hidden");
        }
    }

    connect() {
        // Initialize Shop2Laser service
        this.shop2laserService = new Shop2LaserService();

        // Listen for clicks outside, and ESC key
        this._handleClickOutside = this.handleClickOutside.bind(this);
        this._handleEscape = this.handleEscape.bind(this);
        document.addEventListener("click", this._handleClickOutside);
        document.addEventListener("keydown", this._handleEscape);
    }

    disconnect() {
        document.removeEventListener("click", this._handleClickOutside);
        document.removeEventListener("keydown", this._handleEscape);
    }

    handleClickOutside(event) {
        // If you click outside any open dropdown => hide it
        this.dropdownTargets.forEach((dropdown) => {
            // If the click is not inside the dropdown & not on the toggle button
            if (
                !dropdown.contains(event.target) &&
                !event.target.closest("[data-action*='task-list#toggleDropdown']")
            ) {
                dropdown.classList.add("hidden");
            }
        });
    }

    handleEscape(event) {
        // Close if ESC pressed
        if (event.key === "Escape") {
            this.dropdownTargets.forEach((dropdown) => {
                dropdown.classList.add("hidden");
            });
        }
    }
}
