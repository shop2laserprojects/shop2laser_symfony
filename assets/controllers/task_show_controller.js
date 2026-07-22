import {Controller} from "@hotwired/stimulus";
import {Shop2LaserService} from '../js/shop2laser-service.js';

export default class extends Controller {
    static targets = ["tab", "content", "statusDisplay"];
    static values = {
        taskUuid: String,
        downloadUrl: String,
        downloadAllUrl: String,
        downloadDocketUrl: String,
        downloadDocketPdfUrl: String
    };

    connect() {
        // Initialize Shop2Laser service
        this.shop2laserService = new Shop2LaserService();

        // Initialize first tab as active
        if (this.tabTargets.length > 0) {
            this.tabTargets[0].classList.add('border-blue-500', 'text-blue-600');
            this.tabTargets[0].classList.remove('border-transparent', 'text-gray-500');
        }
    }

    switchTab(event) {
        const clickedIndex = parseInt(event.currentTarget.dataset.index);

        // Update tab styles
        this.tabTargets.forEach((tab, index) => {
            if (index === clickedIndex) {
                tab.classList.add('border-blue-500', 'text-blue-600');
                tab.classList.remove('border-transparent', 'text-gray-500');
            } else {
                tab.classList.add('border-transparent', 'text-gray-500');
                tab.classList.remove('border-blue-500', 'text-blue-600');
            }
        });

        // Update content visibility
        this.contentTargets.forEach((content, index) => {
            if (index === clickedIndex) {
                content.classList.remove('hidden');
            } else {
                content.classList.add('hidden');
            }
        });
    }

    async downloadSvg(event) {
        event.preventDefault();
        const button = event.currentTarget;
        const side = button.dataset.side;
        const isPreview = button.dataset.preview === 'true';

        await this.handleDownload(button, `${this.downloadUrlValue}/${side}${isPreview ? '?preview=true' : ''}`, !isPreview);
    }

    async downloadAllSvgs(event) {
        event.preventDefault();
        const button = event.currentTarget;

        await this.handleDownload(button, this.downloadAllUrlValue, true);
    }

    async downloadDocketPdf(event) {
        event.preventDefault();
        const button = event.currentTarget;

        await this.handleDownload(button, this.downloadDocketPdfUrlValue, false);
    }

    async handleDownload(button, url, shouldUpdateStatus) {
        const originalText = button.textContent;
        const originalClasses = button.className;

        try {
            // Show loading state
            button.textContent = 'Wird heruntergeladen...';
            button.disabled = true;
            button.className = button.className.replace(/bg-\w+-\d+/, 'bg-gray-400');

            // Make the download request
            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            // Get the filename from the Content-Disposition header
            const contentDisposition = response.headers.get('Content-Disposition');
            let filename = 'download';
            if (contentDisposition) {
                const filenameMatch = contentDisposition.match(/filename\*?=['"]?([^'";]+)['"]?/);
                if (filenameMatch) {
                    filename = decodeURIComponent(filenameMatch[1]);
                }
            }

            // Create blob and download
            const blob = await response.blob();
            const downloadUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = downloadUrl;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(downloadUrl);

            // Update status if needed
            if (shouldUpdateStatus) {
                this.updateStatusDisplay();
            }

            // Show success message
            this.showNotification('Download erfolgreich gestartet', 'success');

        } catch (error) {
            console.error('Download error:', error);
            this.showNotification('Fehler beim Download: ' + error.message, 'error');
        } finally {
            // Restore button state
            button.textContent = originalText;
            button.disabled = false;
            button.className = originalClasses;
        }
    }

    updateStatusDisplay() {
        // Update status display if target exists
        if (this.hasStatusDisplayTarget) {
            this.statusDisplayTarget.textContent = 'Bearbeitet';
            this.statusDisplayTarget.className = 'px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800';
        }
    }

    showNotification(message, type = 'info') {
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

    // Send to Laser functionality using Shop2Laser Service
    async sendToLaser(event) {
        event.preventDefault();
        const button = event.currentTarget;
        const side = button.dataset.side;

        // Use the service to send task to laser
        await this.shop2laserService.sendTask(
            this.taskUuidValue,
            side,
            (message, type) => this.showNotification(message, type)
        );
    }
}
