import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["input", "button", "result"]
    static values = {lookupUrl: String}

    connect() {
        // Shopify Order Lookup Controller connected
    }

    async search() {
        const orderNumber = this.inputTarget.value.trim()

        if (!orderNumber) {
            this.showError(window.Translations.shopify_order_lookup.enter_order_number)
            return
        }

        this.setLoading(true)

        try {
            const response = await fetch(this.lookupUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    orderNumber: orderNumber
                })
            })

            const data = await response.json()

            if (response.ok && data.success) {
                this.showResults(data.order)
            } else {
                let errorMessage = data.message || window.Translations.shopify_order_lookup.order_not_found

                // Add debug information if available
                if (data.debug) {
                    // Keine Debug-Ausgabe mehr
                    errorMessage += this.formatDebugInfo(data.debug)
                }

                this.showError(errorMessage)
            }
        } catch (error) {
            // Keine Debug-Ausgabe mehr
            this.showError(window.Translations.shopify_order_lookup.search_error)
        } finally {
            this.setLoading(false)
        }
    }

    showResults(order) {
        // Keine Debug-Ausgabe mehr

        if (!this.hasResultTarget) {
            // Keine Debug-Ausgabe mehr
            return
        }

        let html = `
            <div class="bg-green-50 border border-green-200 rounded-lg p-4">
                <h4 class="font-medium text-green-800 mb-3 flex items-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    ${window.Translations.shopify_order_lookup.order_found} ${order.name}
                </h4>
                <div class="text-sm text-green-700 mb-3">
                    <strong>${window.Translations.shopify_order_lookup.customer}</strong> ${order.customer || window.Translations.shopify_order_lookup.not_available}<br>
                    <strong>${window.Translations.shopify_order_lookup.date}</strong> ${order.created_at ? new Date(order.created_at).toLocaleDateString('de-DE') : window.Translations.shopify_order_lookup.not_available}
                </div>
        `

        // Line Items mit Custom Properties anzeigen
        if (order.line_items && order.line_items.length > 0) {
            html += `
                <div class="mb-3">
                    <h5 class="font-medium text-green-800 mb-2">${window.Translations.shopify_order_lookup.line_items}</h5>
                    <div class="space-y-3">
            `

            order.line_items.forEach((item, index) => {
                html += `
                    <div class="bg-white p-3 rounded border">
                        <div class="font-medium text-gray-800 mb-2">
                            ${index + 1}. ${item.title} (${item.quantity}x)
                        </div>
                `

                if (item.properties && item.properties.length > 0) {
                    html += `
                        <div class="ml-4 space-y-1">
                            <div class="text-xs font-medium text-gray-600 mb-1">Verwendete Custom Properties:</div>
                    `

                    item.properties.forEach(prop => {
                        html += `
                            <div class="flex items-start gap-2 text-sm">
                                <span class="font-medium text-blue-700 bg-blue-50 px-2 py-0.5 rounded">${prop.name}</span>
                                <span class="text-gray-700">${prop.value}</span>
                            </div>
                        `
                    })

                    html += `</div>`
                } else {
                    html += `
                        <div class="ml-4 text-sm text-gray-500 italic">
                            ${window.Translations.shopify_order_lookup.no_custom_properties}
                        </div>
                    `
                }

                html += `</div>`
            })

            html += `</div></div>`
        } else {
            html += `
                <div class="text-sm text-yellow-700 bg-yellow-50 p-2 rounded">
                    ${window.Translations.shopify_order_lookup.no_line_items}
                </div>
            `
        }

        html += `
                <div class="mt-3 text-xs text-green-600">
                    ${window.Translations.shopify_order_lookup.tip}
                </div>
            </div>
        `

        this.resultTarget.innerHTML = html
        this.resultTarget.classList.remove('hidden')
    }

    showError(message) {
        // Keine Debug-Ausgabe mehr

        if (!this.hasResultTarget) {
            // Keine Debug-Ausgabe mehr
            alert(message)
            return
        }

        this.resultTarget.innerHTML = `
            <div class="bg-red-50 border border-red-200 rounded-lg p-4">
                <div class="flex items-center">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-red-500 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="text-red-700">${message}</span>
                </div>
            </div>
        `
        this.resultTarget.classList.remove('hidden')
    }

    setLoading(loading) {
        if (loading) {
            this.buttonTarget.disabled = true
            this.buttonTarget.innerHTML = `
                <svg class="animate-spin h-4 w-4 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                ${window.Translations.shopify_order_lookup.searching}
            `
        } else {
            this.buttonTarget.disabled = false
            this.buttonTarget.innerHTML = `
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                ${window.Translations.shopify_order_lookup.search}
            `
        }
    }

    formatDebugInfo(debug) {
        let debugHtml = '<div class="mt-3 text-xs text-gray-600 bg-gray-50 p-2 rounded">'
        debugHtml += `<div class="font-semibold mb-1">${window.Translations.shopify_order_lookup.debug_info}</div>`

        if (debug.original_input) {
            debugHtml += `<div>${window.Translations.shopify_order_lookup.input} ${debug.original_input}</div>`
        }

        if (debug.cleaned_input) {
            debugHtml += `<div>${window.Translations.shopify_order_lookup.cleaned} ${debug.cleaned_input}</div>`
        }

        if (debug.queries_tried && debug.queries_tried.length > 0) {
            debugHtml += `<div class="mt-2">${window.Translations.shopify_order_lookup.attempts}</div>`
            debug.queries_tried.forEach((attempt, index) => {
                debugHtml += `<div class="ml-2 text-xs">`
                debugHtml += `${index + 1}. ${attempt.type}: "${attempt.query}"`
                if (attempt.response) {
                    debugHtml += ` → ${attempt.response}`
                }
                if (attempt.error) {
                    debugHtml += ` → Fehler: ${attempt.error}`
                }
                debugHtml += `</div>`
            })
        }

        if (debug.final_error) {
            debugHtml += `<div class="mt-2 text-red-600">${window.Translations.shopify_order_lookup.final_error} ${debug.final_error}</div>`
        }

        debugHtml += '</div>'
        return debugHtml
    }

    // Enter-Taste im Eingabefeld
    inputTargetConnected() {
        this.inputTarget.addEventListener('keypress', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault()
                this.search()
            }
        })
    }
}
