import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["modal", "content"]
    static values = {
        translations: Object
    }

    showDetails(event) {
        const details = JSON.parse(event.currentTarget.dataset.details)
        this.populateModal(details)
        this.modalTarget.classList.remove("hidden")
    }

    closeModal() {
        this.modalTarget.classList.add("hidden")
    }

    populateModal(details) {
        const channelName = details.channel_name || details.source
        const t = this.translationsValue || {}
        const jsT = window.Translations?.order_import_results || {}

        let html = `
            <div class="space-y-4">
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                    <div class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <span class="text-blue-700">${t.orders_created || 'Importiert'}:</span>
                            <span class="font-medium text-blue-900">${details.imported}</span>
                        </div>
                        <div>
                            <span class="text-blue-700">${t.orders_updated || 'Aktualisiert'}:</span>
                            <span class="font-medium text-blue-900">${details.updated}</span>
                        </div>
                        <div>
                            <span class="text-blue-700">${t.orders_skipped || 'Übersprungen'}:</span>
                            <span class="font-medium text-blue-900">${details.skipped}</span>
                        </div>
                        <div>
                            <span class="text-blue-700">${t.errors || 'Fehler'}:</span>
                            <span class="font-medium ${details.errors > 0 ? 'text-red-600' : 'text-blue-900'}">${details.errors}</span>
                        </div>
                        <div>
                            <span class="text-blue-700">${t.positions_created || 'Positionen erstellt'}:</span>
                            <span class="font-medium text-blue-900">${details.positions_created}</span>
                        </div>
                        <div>
                            <span class="text-blue-700">${t.total_processed || 'Gesamt verarbeitet'}:</span>
                            <span class="font-medium text-blue-900">${details.total_processed}</span>
                        </div>
                    </div>
                </div>
        `

        // Add error details if they exist
        if (details.error_details && details.error_details.length > 0) {
            html += `
                <div class="bg-red-50 border border-red-200 rounded-lg p-4">
                    <h4 class="font-medium text-red-900 mb-2">${jsT.error_details_title || 'Fehler-Details'}:</h4>
                    <div class="space-y-2">
            `

            details.error_details.forEach(error => {
                const orderLabel = jsT.order_label || 'Bestellung'
                const unknownOrder = jsT.unknown_order || 'unbekannt'
                html += `
                    <div class="text-sm text-red-800">
                        <strong>${orderLabel} ${error.order_number || unknownOrder}:</strong> ${error.message || error}
                    </div>
                `
            })

            html += `
                    </div>
                </div>
            `
        }

        html += `
            </div>
        `

        this.contentTarget.innerHTML = html
    }
}
