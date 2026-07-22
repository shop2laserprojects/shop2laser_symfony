import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["changePlanButton"]

    connect() {
        // Only add click event listener to prevent navigation when disabled
        if (this.hasChangePlanButtonTarget) {
            this.changePlanButtonTarget.addEventListener('click', this.handleButtonClick.bind(this))
        }
    }

    disconnect() {
        // Clean up event listener
        if (this.hasChangePlanButtonTarget) {
            this.changePlanButtonTarget.removeEventListener('click', this.handleButtonClick.bind(this))
        }
    }

    handleButtonClick(event) {
        // Check if button has aria-disabled attribute (server-side disabled)
        if (this.changePlanButtonTarget.getAttribute('aria-disabled') === 'true') {
            event.preventDefault()
            event.stopPropagation()
            return false
        }
    }
}
