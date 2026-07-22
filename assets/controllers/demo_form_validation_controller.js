import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["channelsError", "crmsError", "submitButton"]

    connect() {
        this.validateAllGroups()
    }

    validateAllGroups() {
        // Validate channels
        const channelsValid = this.isGroupValid("channels")
        if (this.hasChannelsErrorTarget) {
            this.toggleError(this.channelsErrorTarget, !channelsValid)
        }

        // Validate CRMs only if the CRM section is visible
        const crmsValid = this.isGroupVisible("crms") ? this.isGroupValid("crms") : true
        if (this.hasCrmsErrorTarget) {
            this.toggleError(this.crmsErrorTarget, !crmsValid)
        }

        // Update form submission state
        this.updateFormSubmissionState()
    }

    validateForm(event) {
        const channelsValid = this.isGroupValid("channels")
        const crmsValid = this.isGroupVisible("crms") ? this.isGroupValid("crms") : true

        if (!channelsValid || !crmsValid) {
            event.preventDefault()

            if (!channelsValid && this.hasChannelsErrorTarget) {
                this.toggleError(this.channelsErrorTarget, true)
            }
            if (!crmsValid && this.hasCrmsErrorTarget) {
                this.toggleError(this.crmsErrorTarget, true)
            }
        }
    }

    toggleError(errorElement, show) {
        if (show) {
            errorElement.classList.remove("hidden")
        } else {
            errorElement.classList.add("hidden")
        }
    }

    updateFormSubmissionState() {
        const channelsValid = this.isGroupValid("channels")
        const crmsValid = this.isGroupVisible("crms") ? this.isGroupValid("crms") : true

        if (this.hasSubmitButtonTarget) {
            const submitButton = this.submitButtonTarget
            submitButton.disabled = !(channelsValid && crmsValid)

            if (channelsValid && crmsValid) {
                submitButton.classList.remove("opacity-50", "cursor-not-allowed")
                submitButton.classList.add("hover:bg-blue-700")
            } else {
                submitButton.classList.add("opacity-50", "cursor-not-allowed")
                submitButton.classList.remove("hover:bg-blue-700")
            }
        }
    }

    isGroupValid(groupName) {
        const checkboxes = this.element.querySelectorAll(`input[name="${groupName}[]"]`)
        return Array.from(checkboxes).some(checkbox => checkbox.checked)
    }

    isGroupVisible(groupName) {
        const checkboxes = this.element.querySelectorAll(`input[name="${groupName}[]"]`)
        if (checkboxes.length === 0) return false

        // Check if any of the checkboxes or their parent containers are visible
        return Array.from(checkboxes).some(checkbox => {
            let element = checkbox
            while (element && element !== this.element) {
                if (element.classList && element.classList.contains('hidden')) {
                    return false
                }
                element = element.parentElement
            }
            return true
        })
    }
}
