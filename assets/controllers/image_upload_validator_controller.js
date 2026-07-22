import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["fileInput", "requirements", "formatCheck", "sizeCheck", "animationCheck", "linkedImagesCheck", "form"]

    connect() {
        this.validateFile()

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

    async onFormSubmit(event) {
        // Validate file on form submission
        const isValid = await this.validateFile()

        // Only prevent form submission if file is selected AND invalid
        // Let server handle validation if no file is selected (required field validation)
        if (this.fileInputTarget.files.length > 0 && !isValid) {
            event.preventDefault()
            event.stopPropagation()

            // Scroll to the file input field for better UX
            this.fileInputTarget.scrollIntoView({behavior: 'smooth', block: 'center'})

            // Add a temporary error class to highlight the issue
            this.fileInputTarget.classList.add('border-red-500')
            setTimeout(() => {
                this.fileInputTarget.classList.remove('border-red-500')
            }, 2000)

            // Add a custom error message that persists
            this.showErrorMessage(this.fileInputTarget.dataset.imageUploadValidatorErrorMessageValue || 'Please ensure your file meets all requirements.')
        }
    }

    async validateFile() {
        const fileInput = this.fileInputTarget
        const file = fileInput.files[0]

        if (!file) {
            // No file selected - reset all indicators
            this.updateRequirement('formatCheck', false)
            this.updateRequirement('sizeCheck', false)
            this.updateRequirement('animationCheck', false)
            this.updateRequirement('linkedImagesCheck', false)
            this.resetFileInputStyling()
            this.hideErrorMessage()
            return true // Allow form submission if no file is selected (handled by required validation)
        }

        // Check each requirement
        const requirements = {
            formatCheck: file.type === 'image/svg+xml',
            sizeCheck: file.size <= 2 * 1024 * 1024, // 2MB in bytes
            animationCheck: await this.checkForAnimations(file),
            linkedImagesCheck: await this.checkForLinkedImages(file)
        }


        // Update visual indicators
        this.updateRequirement('formatCheck', requirements.formatCheck)
        this.updateRequirement('sizeCheck', requirements.sizeCheck)
        this.updateRequirement('animationCheck', requirements.animationCheck)
        this.updateRequirement('linkedImagesCheck', requirements.linkedImagesCheck)

        // Check if all requirements are met
        const allValid = Object.values(requirements).every(req => req === true)

        // Update file input field styling and error messages
        if (allValid) {
            this.fileInputTarget.classList.remove('border-red-500', 'border-yellow-500')
            this.fileInputTarget.classList.add('border-green-500')
            this.hideErrorMessage()
        } else {
            this.fileInputTarget.classList.remove('border-green-500', 'border-red-500')
            this.fileInputTarget.classList.add('border-yellow-500')
            this.showErrorMessage(this.fileInputTarget.dataset.imageUploadValidatorErrorMessageValue || 'Please ensure your file meets all requirements Test.')
        }

        return allValid
    }

    async checkForLinkedImages(file) {

        // Only check SVG files
        if (file.type !== 'image/svg+xml') {
            return true // Not an SVG, so linked images check passes
        }

        try {
            const svgContent = await this.readFileAsText(file)

            // Check for linked images (external image references)
            const linkedImagePatterns = [
                /<image[^>]+href\s*=\s*["']https?:\/\/[^"']+["']/i,
                /<image[^>]+xlink:href\s*=\s*["']https?:\/\/[^"']+["']/i,
                /<image[^>]+href\s*=\s*["']\/\/[^"']+["']/i,
                /<image[^>]+xlink:href\s*=\s*["']\/\/[^"']+["']/i
            ]

            for (const pattern of linkedImagePatterns) {
                if (pattern.test(svgContent)) {
                    return false
                }
            }

            return true

        } catch (error) {
            return false // If we can't read the file, assume it's invalid
        }
    }

    async checkForAnimations(file) {

        // Only check SVG files
        if (file.type !== 'image/svg+xml') {
            return true // Not an SVG, so animation check passes
        }

        try {
            const svgContent = await this.readFileAsText(file)

            // Check for animation elements
            const animationElements = [
                '<animate',
                '<animateTransform',
                '<animateMotion',
                '<animateColor',
                '<set' // SVG set element can also be used for animation
            ]

            for (const element of animationElements) {
                if (svgContent.toLowerCase().includes(element.toLowerCase())) {
                    return false
                }
            }

            // Check for CSS animations
            const cssAnimationPatterns = [
                /@keyframes\s+/i,
                /animation\s*:/i,
                /animation-name\s*:/i,
                /animation-duration\s*:/i,
                /-webkit-animation\s*:/i,
                /-moz-animation\s*:/i
            ]

            for (const pattern of cssAnimationPatterns) {
                if (pattern.test(svgContent)) {
                    return false
                }
            }

            // Check for JavaScript
            if (svgContent.toLowerCase().includes('<script')) {
                return false
            }

            // Check for event handlers that could trigger animations
            const eventHandlers = [
                'onload=',
                'onclick=',
                'onmouseover=',
                'onmouseout=',
                'onanimationstart=',
                'onanimationend=',
                'ontransitionend='
            ]

            for (const handler of eventHandlers) {
                if (svgContent.toLowerCase().includes(handler.toLowerCase())) {

                    return false
                }
            }


            return true

        } catch (error) {
            return false // If we can't read the file, assume it's invalid
        }
    }

    readFileAsText(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader()
            reader.onload = (e) => resolve(e.target.result)
            reader.onerror = (e) => reject(e)
            reader.readAsText(file)
        })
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
        // Remove any existing error messages
        this.hideErrorMessage()

        // Create new error message
        const errorMessage = document.createElement('div')
        errorMessage.className = 'mt-2 text-red-500 text-sm font-medium bg-red-50 border border-red-200 rounded-md p-2'
        errorMessage.setAttribute('data-error-message', 'true')
        errorMessage.textContent = message

        // Add the error message after the file input field
        this.fileInputTarget.parentNode.appendChild(errorMessage)
    }

    hideErrorMessage() {
        const existingError = this.fileInputTarget.parentNode.querySelector('[data-error-message="true"]')
        if (existingError) {
            existingError.remove()
        }
    }

    // Method to check if file is valid (can be called from form submission)
    async isFileValid() {
        return await this.validateFile()
    }
}
