import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["password", "requirements", "minLength", "uppercase", "lowercase", "number", "specialChar", "form"]

    connect() {
        this.validatePassword()

        // Add form submit event listener if form target exists
        if (this.hasFormTarget) {
            this.formTarget.addEventListener('submit', this.onFormSubmit.bind(this))
        } else {
            // If no specific form target, find the closest form
            const closestForm = this.element.closest('form')
            if (closestForm) {
                closestForm.addEventListener('submit', this.onFormSubmit.bind(this))
            }
        }
    }

    onFormSubmit(event) {
        // Validate password on form submission
        const isValid = this.validatePassword()

        // If password is not valid, prevent form submission
        if (!isValid) {
            event.preventDefault()
            event.stopPropagation()

            // Scroll to the password field for better UX
            this.passwordTarget.scrollIntoView({behavior: 'smooth', block: 'center'})

            // Add a temporary error class to highlight the issue
            this.passwordTarget.classList.add('border-red-500')
            setTimeout(() => {
                this.passwordTarget.classList.remove('border-red-500')
            }, 2000)

            // Add a custom error message
            const errorMessage = document.createElement('div')
            errorMessage.className = 'mt-2 text-red-500 text-sm'
            errorMessage.textContent = 'Please make sure your password meets all requirements.'

            // Remove any existing error messages
            const existingError = this.passwordTarget.parentNode.querySelector('.text-red-500')
            if (existingError) {
                existingError.remove()
            }

            // Add the error message after the password field
            this.passwordTarget.parentNode.appendChild(errorMessage)
        }
    }

    validatePassword() {
        const password = this.passwordTarget.value

        // Check each requirement
        const requirements = {
            minLength: password.length >= 8,
            uppercase: /[A-Z]/.test(password),
            lowercase: /[a-z]/.test(password),
            number: /[0-9]/.test(password),
            specialChar: /[!@#$%^&*(),.?":{}|<>]/.test(password)
        }

        // Update visual indicators
        this.updateRequirement('minLength', requirements.minLength)
        this.updateRequirement('uppercase', requirements.uppercase)
        this.updateRequirement('lowercase', requirements.lowercase)
        this.updateRequirement('number', requirements.number)
        this.updateRequirement('specialChar', requirements.specialChar)

        // Check if all requirements are met
        const allValid = Object.values(requirements).every(req => req === true)

        // Update password field styling
        if (password.length > 0) {
            if (allValid) {
                this.passwordTarget.classList.remove('border-red-500', 'border-yellow-500')
                this.passwordTarget.classList.add('border-green-500')
            } else {
                this.passwordTarget.classList.remove('border-green-500', 'border-red-500')
                this.passwordTarget.classList.add('border-yellow-500')
            }
        } else {
            this.passwordTarget.classList.remove('border-green-500', 'border-yellow-500', 'border-red-500')
        }

        return allValid
    }

    updateRequirement(requirement, isValid) {
        const targetName = requirement + 'Target'
        if (this.targets.has(requirement)) {
            const element = this[targetName]
            const icon = element.querySelector('.requirement-icon')
            const text = element.querySelector('.requirement-text')

            if (isValid) {
                element.classList.remove('text-gray-700')
                element.classList.add('text-green-600')
                if (icon) {
                    icon.innerHTML = '✓'
                    icon.classList.remove('text-gray-700')
                    icon.classList.add('text-green-600')
                }
                if (text) {
                    text.classList.remove('text-gray-700')
                    text.classList.add('text-green-600')
                }
            } else {
                element.classList.remove('text-green-600')
                element.classList.add('text-gray-700')
                if (icon) {
                    icon.innerHTML = '✓'
                    icon.classList.remove('text-green-600')
                    icon.classList.add('text-gray-700')
                }
                if (text) {
                    text.classList.remove('text-green-600')
                    text.classList.add('text-gray-700')
                }
            }
        }
    }

    // Method to check if password is valid (can be called from form submission)
    isPasswordValid() {
        return this.validatePassword()
    }
}
