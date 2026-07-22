import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["newPassword", "confirmPassword", "currentPassword"]

    connect() {
        // Find the form and add submit event listener
        this.form = this.element
        if (this.form) {
            this.form.addEventListener('submit', this.onFormSubmit.bind(this))
        }

        // Find the password fields if not explicitly targeted
        if (!this.hasNewPasswordTarget) {
            this.newPasswordField = this.element.querySelector('#newPassword')
        } else {
            this.newPasswordField = this.newPasswordTarget
        }

        if (!this.hasConfirmPasswordTarget) {
            this.confirmPasswordField = this.element.querySelector('#confirmPassword')
        } else {
            this.confirmPasswordField = this.confirmPasswordTarget
        }

        if (!this.hasCurrentPasswordTarget) {
            this.currentPasswordField = this.element.querySelector('#currentPassword')
        } else {
            this.currentPasswordField = this.currentPasswordTarget
        }
    }

    onFormSubmit(event) {
        let isValid = true

        // Remove any existing error messages
        this.removeErrorMessages()

        // Check if current password is empty
        if (this.currentPasswordField && this.currentPasswordField.value.trim() === '') {
            this.addErrorMessage(this.currentPasswordField, 'Das aktuelle Passwort ist erforderlich')
            isValid = false
        }

        // Check if passwords match
        if (this.newPasswordField && this.confirmPasswordField) {
            if (this.newPasswordField.value !== this.confirmPasswordField.value) {
                this.addErrorMessage(this.confirmPasswordField, 'Die Passwörter stimmen nicht überein')
                isValid = false
            }
        }

        if (!isValid) {
            event.preventDefault()
            event.stopPropagation()

            // Scroll to the first error
            const firstError = this.element.querySelector('.text-red-500')
            if (firstError) {
                firstError.scrollIntoView({behavior: 'smooth', block: 'center'})
            }
        }
    }

    removeErrorMessages() {
        const errorMessages = this.element.querySelectorAll('.password-error-message')
        errorMessages.forEach(message => message.remove())
    }

    addErrorMessage(field, message) {
        // Add error styling to the field
        field.classList.add('border-red-500')

        // Create error message element
        const errorMessage = document.createElement('div')
        errorMessage.className = 'mt-2 text-red-500 text-sm password-error-message'
        errorMessage.textContent = message

        // Add the error message after the field
        field.parentNode.appendChild(errorMessage)
    }
}
