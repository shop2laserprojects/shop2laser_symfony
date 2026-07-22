import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["fileInput", "requirements", "formatCheck", "sizeCheck", "form"]

    connect() {
        this.validateFile()

        if (this.hasFormTarget) {
            this.formTarget.addEventListener('submit', this.onFormSubmit.bind(this))
        } else {
            const closestForm = this.element.closest('form')
            if (closestForm) {
                closestForm.addEventListener('submit', this.onFormSubmit.bind(this))
            }
        }
    }

    async onFormSubmit(event) {
        const isValid = await this.validateFile()
        if (this.fileInputTarget.files.length > 0 && !isValid) {
            event.preventDefault()
            event.stopPropagation()

            this.fileInputTarget.scrollIntoView({behavior: 'smooth', block: 'center'})
            this.fileInputTarget.classList.add('border-red-500')
            setTimeout(() => {
                this.fileInputTarget.classList.remove('border-red-500')
            }, 2000)

            this.showErrorMessage(
                this.fileInputTarget.dataset.imageUploadValidatorErrorMessageValue ||
                window.Translations?.font_upload_validator?.requirements_error ||
                'Please ensure your file meets all requirements.'
            )
        }
    }

    async validateFile() {
        const fileInput = this.fileInputTarget
        const file = fileInput.files[0]

        if (!file) {
            this.updateRequirement('formatCheck', false)
            this.updateRequirement('sizeCheck', false)
            this.resetFileInputStyling()
            this.hideErrorMessage()
            return true
        }

        const requirements = {
            formatCheck: this.isTTF(file),
            sizeCheck: file.size <= 10 * 1024 * 1024
        }

        this.updateRequirement('formatCheck', requirements.formatCheck)
        this.updateRequirement('sizeCheck', requirements.sizeCheck)

        const allValid = Object.values(requirements).every(req => req === true)

        if (allValid) {
            this.fileInputTarget.classList.remove('border-red-500', 'border-yellow-500')
            this.fileInputTarget.classList.add('border-green-500')
            this.hideErrorMessage()
        } else {
            this.fileInputTarget.classList.remove('border-green-500', 'border-red-500')
            this.fileInputTarget.classList.add('border-yellow-500')
            this.showErrorMessage(
                this.fileInputTarget.dataset.imageUploadValidatorErrorMessageValue ||
                window.Translations?.font_upload_validator?.requirements_error ||
                'Please ensure your file meets all requirements.'
            )
        }

        return allValid
    }

    isTTF(file) {
        const name = file.name.toLowerCase()
        const allowedExtensions = ['.ttf']
        return allowedExtensions.some(ext => name.endsWith(ext))
    }

    resetFileInputStyling() {
        this.fileInputTarget.classList.remove('border-green-500', 'border-yellow-500', 'border-red-500')
    }

    updateRequirement(requirement, isValid) {
        const targetName = requirement + 'Target'
        if (this.targets.has(requirement)) {
            const element = this[targetName]
            const icon = element.querySelector('.requirement-icon')
            const text = element.querySelector('.requirement-text')

            if (isValid) {
                element.classList.remove('text-gray-400')
                element.classList.add('text-green-500')
                if (icon) {
                    icon.innerHTML = '✓'
                    icon.classList.remove('text-gray-400')
                    icon.classList.add('text-green-500')
                }
                if (text) {
                    text.classList.remove('text-gray-400')
                    text.classList.add('text-green-500')
                }
            } else {
                element.classList.remove('text-green-500')
                element.classList.add('text-gray-400')
                if (icon) {
                    icon.innerHTML = '✓'
                    icon.classList.remove('text-green-500')
                    icon.classList.add('text-gray-400')
                }
                if (text) {
                    text.classList.remove('text-green-500')
                    text.classList.add('text-gray-400')
                }
            }
        }
    }

    showErrorMessage(message) {
        this.hideErrorMessage()

        const errorMessage = document.createElement('div')
        errorMessage.className = 'mt-2 text-red-500 text-sm font-medium bg-red-50 border border-red-200 rounded-md p-2'
        errorMessage.setAttribute('data-error-message', 'true')
        errorMessage.textContent = message

        this.fileInputTarget.parentNode.appendChild(errorMessage)
    }

    hideErrorMessage() {
        const existingError = this.fileInputTarget.parentNode.querySelector('[data-error-message="true"]')
        if (existingError) {
            existingError.remove()
        }
    }

    async isFileValid() {
        return await this.validateFile()
    }
}
