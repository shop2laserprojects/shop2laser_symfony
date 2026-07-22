import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["modal", "form", "submitButton", "detailsModal", "detailsContent"]
    static values = {autoRefresh: Boolean, translations: Object}

    connect() {
        if (this.autoRefreshValue) {
            this.startPolling()
        }
    }

    disconnect() {
        this.stopPolling()
    }

    openModal() {
        this.modalTarget.classList.remove('hidden')
    }

    closeModal() {
        this.modalTarget.classList.add('hidden')
    }

    closeDetailsModal() {
        this.detailsModalTarget.classList.add('hidden')
    }

    async submitImport(event) {
        event.preventDefault()

        const formData = new FormData(this.formTarget)
        const selectedChannels = formData.getAll('channels[]')

        if (selectedChannels.length === 0) {
            alert('Bitte wählen Sie mindestens einen Channel aus.')
            return
        }

        // Disable submit button
        this.submitButtonTarget.disabled = true
        this.submitButtonTarget.textContent = 'Import wird gestartet...'

        try {
            const response = await fetch('/product/import/schedule', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`)
            }

            const result = await response.json()

            if (result.status === 'success') {
                this.closeModal()
                this.showSuccessMessage(result.message)

                // Start polling for status updates
                this.currentJobId = result.jobId
                this.startPolling()

                // Use Turbo to visit the page instead of reload
                setTimeout(() => {
                    if (window.Turbo) {
                        window.Turbo.visit(window.location.href)
                    } else {
                        window.location.reload()
                    }
                }, 1000)
            } else {
                this.showErrorMessage(result.message || 'Ein unbekannter Fehler ist aufgetreten.')
            }
        } catch (error) {
            this.showErrorMessage('Ein Fehler ist aufgetreten. Bitte versuchen Sie es erneut.')
        } finally {
            // Re-enable submit button
            this.submitButtonTarget.disabled = false
            this.submitButtonTarget.textContent = 'Import starten'
        }
    }

    showDetails(event) {
        const details = JSON.parse(event.currentTarget.dataset.details)
        const translations = this.translationsValue || {}
        let content = '<div class="space-y-4">'

        for (const [channel, data] of Object.entries(details)) {
            content += `
                <div class="border rounded-lg p-4">
                    <h4 class="font-bold text-gray-700 mb-2 uppercase">${channel}</h4>
                    <div class="grid grid-cols-3 gap-4 text-sm">
                        <div>
                            <span class="text-green-600 font-medium">${data.imported || 0}</span>
                            <span class="text-gray-600">${translations.imported || 'imported'}</span>
                        </div>
                        <div>
                            <span class="text-blue-600 font-medium">${data.existing || 0}</span>
                            <span class="text-gray-600">${translations.existing || 'already existing'}</span>
                        </div>
                        <div>
                            <span class="text-red-600 font-medium">${data.errors || 0}</span>
                            <span class="text-gray-600">${translations.errors || 'errors'}</span>
                        </div>
                    </div>
                    ${data.error_message ? `<div class="mt-2 text-sm text-red-600">${data.error_message}</div>` : ''}
                </div>
            `
        }

        content += '</div>'
        this.detailsContentTarget.innerHTML = content
        this.detailsModalTarget.classList.remove('hidden')
    }

    startPolling() {
        if (this.pollingInterval) {
            return
        }

        this.pollingInterval = setInterval(async () => {
            try {
                // Check if there's a running import by looking for the status banner
                const statusBanner = document.querySelector('[data-controller="product-import"] .animate-spin')

                if (statusBanner) {
                    // There's a running import, check if it's still running
                    const response = await fetch('/product/import/available-channels')
                    const data = await response.json()

                    // If we can schedule new imports, the current one is done
                    if (data.hasChannels && !data.hasRunningImport) {
                        // Import is done, refresh the page
                        if (window.Turbo) {
                            window.Turbo.visit(window.location.href)
                        } else {
                            window.location.reload()
                        }
                    }
                } else {
                    // No running import visible, stop polling
                    this.stopPolling()
                }
            } catch (error) {
            }
        }, 3000) // Poll every 3 seconds
    }

    stopPolling() {
        if (this.pollingInterval) {
            clearInterval(this.pollingInterval)
            this.pollingInterval = null
        }
    }

    showSuccessMessage(message) {
        this.showMessage(message, 'success')
    }

    showErrorMessage(message) {
        this.showMessage(message, 'error')
    }

    showMessage(message, type) {
        // Create a simple toast notification
        const toast = document.createElement('div')
        toast.className = `fixed top-4 right-4 p-4 rounded-md shadow-lg z-50 ${
            type === 'success' ? 'bg-green-500 text-white' : 'bg-red-500 text-white'
        }`
        toast.textContent = message

        document.body.appendChild(toast)

        // Remove after 5 seconds
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast)
            }
        }, 5000)
    }
}
