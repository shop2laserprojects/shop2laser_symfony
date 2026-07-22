// JavaScript
import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = [
        "uploadForm",
        "fileInput",
        "dropzone",
        "dropzoneContent",
        "selectedFile",
        "fileName",
        "submitButton",
        "statusSection",
        "statusTitle",
        "statusMessage",
        "resultsModal",
        "resultsContent"
    ]

    // i18n-Werte werden über data-order-import-i18n-value injiziert
    static values = {
        i18n: Object
    }

    connect() {}

    handleFileSelect(event) {
        const file = event.target.files[0]
        if (file) {
            this.selectFile(file)
        }
    }

    openFileDialog() {
        this.fileInputTarget.click()
    }

    handleDragOver(event) {
        event.preventDefault()
        this.dropzoneTarget.classList.add('border-blue-400', 'bg-blue-50')
    }

    handleDragEnter(event) {
        event.preventDefault()
        this.dropzoneTarget.classList.add('border-blue-400', 'bg-blue-50')
    }

    handleDragLeave(event) {
        event.preventDefault()
        if (!this.dropzoneTarget.contains(event.relatedTarget)) {
            this.dropzoneTarget.classList.remove('border-blue-400', 'bg-blue-50')
        }
    }

    handleDrop(event) {
        event.preventDefault()
        this.dropzoneTarget.classList.remove('border-blue-400', 'bg-blue-50')

        const files = event.dataTransfer.files
        if (files.length > 0) {
            const file = files[0]
            this.selectFile(file)

            const dataTransfer = new DataTransfer()
            dataTransfer.items.add(file)
            this.fileInputTarget.files = dataTransfer.files
        }
    }

    selectFile(file) {
        const t = this.i18nValue

        if (!file.name.toLowerCase().endsWith('.json')) {
            alert(t.invalid_format || t.file_required)
            return
        }

        if (file.size > 10 * 1024 * 1024) {
            alert(t.file_too_large)
            return
        }

        this.fileNameTarget.textContent = file.name
        this.dropzoneContentTarget.classList.add('hidden')
        this.selectedFileTarget.classList.remove('hidden')
        this.submitButtonTarget.disabled = false
    }

    handleUpload(event) {
        event.preventDefault()
        const t = this.i18nValue

        const formData = new FormData(this.uploadFormTarget)

        if (!this.fileInputTarget.files[0]) {
            alert(t.file_required)
            return
        }

        this.showStatus(t.uploading, t.processing_message)
        this.submitButtonTarget.disabled = true
        this.submitButtonTarget.textContent = t.button_processing

        fetch('/order/import/upload', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    this.showStatus(t.processing_failed, data.error)
                    this.showResults({
                        total_processed: 0,
                        orders_created: 0,
                        orders_updated: 0,
                        orders_skipped: 0,
                        positions_created: 0,
                        errors: 1,
                        error_details: [{ row: null, message: data.error }]
                    })
                    this.submitButtonTarget.disabled = false
                    this.submitButtonTarget.textContent = t.button_start_import
                } else if (data.status === 'success' && data.jobId) {
                    this.showStatus(t.running, t.background_processing)
                    this.submitButtonTarget.textContent = t.button_import_started
                    this.pollJobStatus(data.jobId)
                } else if (data.status === 'completed' && data.stats) {
                    this.showResults(data.stats)
                }
            })
            .catch(() => {
                this.showStatus(t.upload_failed, t.unknown_error)
                this.showResults({
                    total_processed: 0,
                    orders_created: 0,
                    orders_updated: 0,
                    orders_skipped: 0,
                    positions_created: 0,
                    errors: 1,
                    error_details: [{ row: null, message: t.upload_failed }]
                })
                this.submitButtonTarget.disabled = false
                this.submitButtonTarget.textContent = t.button_start_import
            })
    }

    showStatus(title, message) {
        this.statusTitleTarget.textContent = title
        // Convert \n to <br> for better formatting
        const formattedMessage = (message || '').replace(/\n/g, '<br>')
        this.statusMessageTarget.innerHTML = formattedMessage
        this.statusSectionTarget.classList.remove('hidden')
    }

    hideStatus() {
        this.statusSectionTarget.classList.add('hidden')
    }

    showResults(results) {
        this.hideStatus()

        // Prepare data for the order_import_results_controller
        const detailsData = {
            channel_name: 'Order Import',
            imported: results.orders_created || 0,
            updated: results.orders_updated || 0,
            skipped: results.orders_skipped || 0,
            errors: results.errors || 0,
            positions_created: results.positions_created || 0,
            total_processed: results.total_processed || 0,
            error_details: results.error_details || []
        }

        // Find the order_import_results_controller and trigger the showDetails method
        const resultsController = this.application.getControllerForElementAndIdentifier(
            document.querySelector('[data-controller*="order-import-results"]'),
            'order-import-results'
        )

        if (resultsController) {
            // Create a fake event with the details data
            const fakeEvent = {
                currentTarget: {
                    dataset: {
                        details: JSON.stringify(detailsData)
                    }
                }
            }
            resultsController.showDetails(fakeEvent)
        } else {
            // Fallback: use the original modal if the results controller is not available
            this.showResultsFallback(results)
        }
    }

    showResultsFallback(results) {
        const t = this.i18nValue
        const safeNum = (v) => (typeof v === 'number' ? v : (parseInt(v, 10) || 0))
        const faded = (v) => (safeNum(v) === 0 ? 'opacity-35' : '')

        const summaryHtml = `
            <div class="divide-y divide-gray-200">
                <div class="flex justify-between py-2 ${faded(results.total_processed)}">
                    <span class="text-gray-700">${t.results.total_processed}:</span>
                    <span class="font-bold">${safeNum(results.total_processed)}</span>
                </div>
                <div class="flex justify-between py-2 ${faded(results.orders_created)}">
                    <span class="text-gray-700">${t.results.orders_created}:</span>
                    <span class="font-bold">${safeNum(results.orders_created)}</span>
                </div>
                <div class="flex justify-between py-2 ${faded(results.orders_updated)}">
                    <span class="text-gray-700">${t.results.orders_updated}:</span>
                    <span class="font-bold">${safeNum(results.orders_updated)}</span>
                </div>
                <div class="flex justify-between py-2 ${faded(results.orders_skipped)}">
                    <span class="text-gray-700">${t.results.orders_skipped}:</span>
                    <span class="font-bold">${safeNum(results.orders_skipped)}</span>
                </div>
                <div class="flex justify-between py-2 ${faded(results.positions_created)}">
                    <span class="text-gray-700">${t.results.positions_created}:</span>
                    <span class="font-bold">${safeNum(results.positions_created)}</span>
                </div>
                <div class="flex justify-between py-2 ${faded(results.errors)}">
                    <span class="text-gray-700">${t.results.errors}:</span>
                    <span class="font-bold text-red-600">${safeNum(results.errors)}</span>
                </div>
            </div>
        `

        const details = Array.isArray(results.error_details) ? results.error_details : []
        let errorsHtml = ''
        if (details.length) {
            const li = details.map((e) => {
                const parts = []
                if (e.row != null) parts.push(`${this.i18nValue.error_line || 'Line'}: ${e.row}`)
                if (e.message) parts.push(e.message)
                if (e.order_number) parts.push(`${this.i18nValue.error_order_number || 'Order'}: ${e.order_number}`)
                if (e.sku) parts.push(`${this.i18nValue.error_sku || 'SKU'}: ${e.sku}`)
                const content = parts.length > 0 ? parts.join(' – ') : (e.message || 'Unknown error')
                return `<li class="list-disc ml-5">${content}</li>`
            }).join('')
            errorsHtml = `
                <div class="mt-4">
                    <h4 class="font-semibold mb-1">${this.i18nValue.error_details_title || 'Error details'}</h4>
                    <ul>${li}</ul>
                </div>
            `
        }

        this.resultsContentTarget.innerHTML = `
            <div class="space-y-2 mb-4">${summaryHtml}</div>
            ${errorsHtml}
        `
        this.resultsModalTarget.classList.remove('hidden')
    }

    closeResults() {
        this.resultsModalTarget.classList.add('hidden')
        this.resetForm()
    }

    pollJobStatus(jobId) {
        const t = this.i18nValue

        const poll = () => {
            fetch(`/order/import/status/${encodeURIComponent(jobId)}`, {
                method: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        this.showStatus(t.error_label, data.error)
                        setTimeout(() => { this.hideStatus(); this.resetForm() }, 5000)
                        return
                    }

                    if (data.status === 'completed') {
                        this.showStatus(t.completed, t.completed_success_message)
                        if (data.importStats) {
                            this.showResults(data.importStats)
                        } else {
                            setTimeout(() => { this.hideStatus(); this.resetForm() }, 3000)
                        }
                    } else if (data.status === 'failed') {
                        this.showStatus(t.failed, data.errorMessage || t.unknown_error)
                        setTimeout(() => { this.hideStatus(); this.resetForm() }, 5000)
                    } else if (data.status === 'running' || data.status === 'pending') {
                        setTimeout(poll, 2000)
                    }
                })
                .catch(() => {
                    this.showStatus(t.error_label, t.could_not_retrieve_status)
                    setTimeout(() => { this.hideStatus(); this.resetForm() }, 5000)
                })
        }

        setTimeout(poll, 1000)
    }

    resetForm() {
        const t = this.i18nValue
        this.uploadFormTarget.reset()
        this.selectedFileTarget.classList.add('hidden')
        this.dropzoneContentTarget.classList.remove('hidden')
        this.submitButtonTarget.disabled = true
        this.submitButtonTarget.textContent = t.button_start_import
    }
}
