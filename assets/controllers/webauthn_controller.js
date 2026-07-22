import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["addButton", "removeButton"]
    static values = {
        registrationUrl: String,
        authenticationUrl: String,
        removeUrl: String,
        credentialId: String,
        locale: String
    }

    connect() {
        // Check if WebAuthn is supported
        if (!window.PublicKeyCredential) {
            this.showError(this.getTranslation('webauthn_not_supported'))
            this.disableButtons()

        }
    }

    async register(event) {
        event.preventDefault()

        // Ask for a name for the security key
        const keyName = prompt(this.getTranslation('enter_key_name'), this.getTranslation('default_key_name'))
        if (!keyName || keyName.trim() === '') {
            return
        }

        try {
            this.setLoading(true)

            // Get registration options from server
            const optionsResponse = await fetch(this.registrationUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({name: keyName.trim()})
            })

            if (!optionsResponse.ok) {
                throw new Error(this.getTranslation('registration_options_error'))
            }

            const options = await optionsResponse.json()

            // Convert base64url to ArrayBuffer for challenge and user.id
            options.challenge = this.base64urlToArrayBuffer(options.challenge)
            options.user.id = this.base64urlToArrayBuffer(options.user.id)

            // Convert excludeCredentials if present
            if (options.excludeCredentials) {
                options.excludeCredentials = options.excludeCredentials.map(cred => ({
                    ...cred,
                    id: this.base64urlToArrayBuffer(cred.id)
                }))
            }

            // Create credential
            const credential = await navigator.credentials.create({
                publicKey: options
            })

            // Prepare credential for server
            const credentialData = {
                id: credential.id,
                rawId: this.arrayBufferToBase64url(credential.rawId),
                response: {
                    clientDataJSON: this.arrayBufferToBase64url(credential.response.clientDataJSON),
                    attestationObject: this.arrayBufferToBase64url(credential.response.attestationObject)
                },
                type: credential.type,
                name: keyName.trim()
            }

            // Send credential to server
            const verifyResponse = await fetch(this.registrationUrlValue + '/verify', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(credentialData)
            })

            if (!verifyResponse.ok) {
                throw new Error(this.getTranslation('verification_error'))
            }

            const result = await verifyResponse.json()

            if (result.success) {
                this.showSuccess(this.getTranslation('key_added_success'))
                // Reload page to show new key
                window.location.reload()
            } else {
                throw new Error(result.error || this.getTranslation('unknown_error'))
            }

        } catch (error) {

            if (error.name === 'NotAllowedError') {
                this.showError(this.getTranslation('registration_cancelled'))
            } else if (error.name === 'InvalidStateError') {
                this.showError(this.getTranslation('key_already_registered'))
            } else if (error.name === 'NotSupportedError') {
                this.showError(this.getTranslation('key_not_supported'))
            } else {
                this.showError(error.message || this.getTranslation('registration_error'))
            }
        } finally {
            this.setLoading(false)
        }
    }

    async remove(event) {
        event.preventDefault()

        if (!confirm(this.getTranslation('remove_key_confirm'))) {
            return
        }

        try {
            this.setLoading(true)

            const response = await fetch(this.removeUrlValue.replace('__ID__', this.credentialIdValue), {
                method: 'DELETE',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })

            if (!response.ok) {
                throw new Error(this.getTranslation('remove_error'))
            }

            const result = await response.json()

            if (result.success) {
                this.showSuccess(this.getTranslation('key_removed_success'))
                // Reload page to update list
                window.location.reload()
            } else {
                throw new Error(result.error || this.getTranslation('unknown_error'))
            }

        } catch (error) {
            this.showError(error.message || this.getTranslation('remove_error'))
        } finally {
            this.setLoading(false)
        }
    }

    async authenticate(event) {
        event.preventDefault()

        try {
            this.setLoading(true)

            // Get authentication options from server
            const optionsResponse = await fetch(this.authenticationUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })

            if (!optionsResponse.ok) {
                throw new Error(this.getTranslation('authentication_options_error'))
            }

            const options = await optionsResponse.json()

            // Convert base64url to ArrayBuffer for challenge
            options.challenge = this.base64urlToArrayBuffer(options.challenge)

            // Convert allowCredentials if present
            if (options.allowCredentials) {
                options.allowCredentials = options.allowCredentials.map(cred => ({
                    ...cred,
                    id: this.base64urlToArrayBuffer(cred.id)
                }))
            }

            // Get credential
            const credential = await navigator.credentials.get({
                publicKey: options
            })

            // Prepare credential for server
            const credentialData = {
                id: credential.id,
                rawId: this.arrayBufferToBase64url(credential.rawId),
                response: {
                    clientDataJSON: this.arrayBufferToBase64url(credential.response.clientDataJSON),
                    authenticatorData: this.arrayBufferToBase64url(credential.response.authenticatorData),
                    signature: this.arrayBufferToBase64url(credential.response.signature),
                    userHandle: credential.response.userHandle ? this.arrayBufferToBase64url(credential.response.userHandle) : null
                },
                type: credential.type
            }

            // Check if user wants to trust this device
            const trustDeviceCheckbox = document.getElementById('_trust_device_webauthn')
            const trustDevice = trustDeviceCheckbox && trustDeviceCheckbox.checked

            // Create form data to include trust device preference
            const formData = new FormData()
            formData.append('credential', JSON.stringify(credentialData))
            if (trustDevice) {
                formData.append('_trusted', '1')
            }

            // Send credential to server
            const verifyResponse = await fetch(this.authenticationUrlValue.replace('/authenticate', '/verify'), {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })

            if (!verifyResponse.ok) {
                throw new Error(this.getTranslation('authentication_error'))
            }

            const result = await verifyResponse.json()

            if (result.success) {
                this.showSuccess(this.getTranslation('authentication_success'))
                // Redirect if provided
                if (result.redirect) {
                    window.location.href = result.redirect
                } else {
                    window.location.reload()
                }
            } else {
                throw new Error(result.error || this.getTranslation('unknown_error'))
            }

        } catch (error) {

            if (error.name === 'NotAllowedError') {
                this.showError(this.getTranslation('authentication_cancelled'))
            } else if (error.name === 'InvalidStateError') {
                this.showError(this.getTranslation('authentication_invalid_state'))
            } else {
                this.showError(error.message || this.getTranslation('authentication_error'))
            }
        } finally {
            this.setLoading(false)
        }
    }

    async authenticateForDisable(event) {
        event.preventDefault()

        try {
            this.setLoading(true)

            // Get authentication options from server
            const optionsResponse = await fetch(this.authenticationUrlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })

            if (!optionsResponse.ok) {
                throw new Error(this.getTranslation('authentication_options_error'))
            }

            const options = await optionsResponse.json()

            // Convert base64url to ArrayBuffer for challenge
            options.challenge = this.base64urlToArrayBuffer(options.challenge)

            // Convert allowCredentials if present
            if (options.allowCredentials) {
                options.allowCredentials = options.allowCredentials.map(cred => ({
                    ...cred,
                    id: this.base64urlToArrayBuffer(cred.id)
                }))
            }

            // Get credential
            const credential = await navigator.credentials.get({
                publicKey: options
            })

            // Mark WebAuthn as verified for disable form
            const webauthnVerifiedInput = document.getElementById('webauthn_verified')
            if (webauthnVerifiedInput) {
                webauthnVerifiedInput.value = 'true'
            }

            // Enable submit button
            const submitButton = document.getElementById('webauthn-submit-btn')
            if (submitButton) {
                submitButton.disabled = false
                submitButton.classList.remove('opacity-50', 'cursor-not-allowed')
            }

            this.showSuccess(this.getTranslation('authentication_success'))

        } catch (error) {

            if (error.name === 'NotAllowedError') {
                this.showError(this.getTranslation('authentication_cancelled'))
            } else if (error.name === 'InvalidStateError') {
                this.showError(this.getTranslation('authentication_invalid_state'))
            } else {
                this.showError(error.message || this.getTranslation('authentication_error'))
            }
        } finally {
            this.setLoading(false)
        }
    }

    // Translation helper
    getTranslation(key) {
        const locale = this.localeValue || document.documentElement.lang || 'en'

        const translations = {
            en: {
                webauthn_not_supported: 'WebAuthn is not supported by this browser.',
                enter_key_name: 'Enter a name for your security key:',
                default_key_name: 'Security Key',
                registration_options_error: 'Error retrieving registration options',
                verification_error: 'Error verifying security key',
                key_added_success: 'Security key successfully added!',
                unknown_error: 'Unknown error',
                registration_cancelled: 'Registration cancelled or not allowed.',
                key_already_registered: 'This security key is already registered.',
                key_not_supported: 'This security key is not supported.',
                registration_error: 'Error adding security key.',
                remove_key_confirm: 'Are you sure you want to remove this security key?',
                remove_error: 'Error removing security key',
                key_removed_success: 'Security key successfully removed!',
                adding: 'Adding...',
                add_hardware_key: 'Add Hardware Key',
                webauthn_not_supported_button: 'WebAuthn not supported',
                authentication_options_error: 'Error retrieving authentication options',
                authentication_error: 'Error authenticating with security key',
                authentication_success: 'Authentication successful!',
                authentication_cancelled: 'Authentication cancelled or not allowed.',
                authentication_invalid_state: 'Invalid authentication state.'
            },
            de: {
                webauthn_not_supported: 'WebAuthn wird von diesem Browser nicht unterstützt.',
                enter_key_name: 'Geben Sie einen Namen für Ihren Sicherheitsschlüssel ein:',
                default_key_name: 'Sicherheitsschlüssel',
                registration_options_error: 'Fehler beim Abrufen der Registrierungsoptionen',
                verification_error: 'Fehler beim Verifizieren des Sicherheitsschlüssels',
                key_added_success: 'Sicherheitsschlüssel erfolgreich hinzugefügt!',
                unknown_error: 'Unbekannter Fehler',
                registration_cancelled: 'Registrierung abgebrochen oder nicht erlaubt.',
                key_already_registered: 'Dieser Sicherheitsschlüssel ist bereits registriert.',
                key_not_supported: 'Dieser Sicherheitsschlüssel wird nicht unterstützt.',
                registration_error: 'Fehler beim Hinzufügen des Sicherheitsschlüssels.',
                remove_key_confirm: 'Sind Sie sicher, dass Sie diesen Sicherheitsschlüssel entfernen möchten?',
                remove_error: 'Fehler beim Entfernen des Sicherheitsschlüssels',
                key_removed_success: 'Sicherheitsschlüssel erfolgreich entfernt!',
                adding: 'Wird hinzugefügt...',
                add_hardware_key: 'Hardware-Schlüssel hinzufügen',
                webauthn_not_supported_button: 'WebAuthn nicht unterstützt',
                authentication_options_error: 'Fehler beim Abrufen der Authentifizierungsoptionen',
                authentication_error: 'Fehler bei der Authentifizierung mit dem Sicherheitsschlüssel',
                authentication_success: 'Authentifizierung erfolgreich!',
                authentication_cancelled: 'Authentifizierung abgebrochen oder nicht erlaubt.',
                authentication_invalid_state: 'Ungültiger Authentifizierungsstatus.'
            }
        }

        return translations[locale]?.[key] || translations.en[key] || key
    }

    // Utility methods
    base64urlToArrayBuffer(base64url) {
        const base64 = base64url.replace(/-/g, '+').replace(/_/g, '/')
        const padded = base64.padEnd(base64.length + (4 - base64.length % 4) % 4, '=')
        const binary = atob(padded)
        const buffer = new ArrayBuffer(binary.length)
        const view = new Uint8Array(buffer)
        for (let i = 0; i < binary.length; i++) {
            view[i] = binary.charCodeAt(i)
        }
        return buffer
    }

    arrayBufferToBase64url(buffer) {
        const bytes = new Uint8Array(buffer)
        let binary = ''
        for (let i = 0; i < bytes.byteLength; i++) {
            binary += String.fromCharCode(bytes[i])
        }
        const base64 = btoa(binary)
        return base64.replace(/\+/g, '-').replace(/\//g, '_').replace(/=/g, '')
    }

    setLoading(loading) {
        if (this.hasAddButtonTarget) {
            this.addButtonTarget.disabled = loading
            this.addButtonTarget.textContent = loading ? this.getTranslation('adding') : this.getTranslation('add_hardware_key')
        }

        if (this.hasRemoveButtonTarget) {
            this.removeButtonTarget.disabled = loading
        }
    }

    disableButtons() {
        if (this.hasAddButtonTarget) {
            this.addButtonTarget.disabled = true
            this.addButtonTarget.textContent = this.getTranslation('webauthn_not_supported_button')
        }
    }

    showSuccess(message) {
        // Create a temporary success message
        const alert = document.createElement('div')
        alert.className = 'mb-4 p-4 rounded-lg bg-green-100 text-green-800'
        alert.textContent = message

        const container = document.querySelector('.max-w-4xl')
        if (container) {
            container.insertBefore(alert, container.firstChild)
            setTimeout(() => alert.remove(), 5000)
        }
    }

    showError(message) {
        // Create a temporary error message
        const alert = document.createElement('div')
        alert.className = 'mb-4 p-4 rounded-lg bg-red-100 text-red-800'
        alert.textContent = message

        const container = document.querySelector('.max-w-4xl')
        if (container) {
            container.insertBefore(alert, container.firstChild)
            setTimeout(() => alert.remove(), 5000)
        }
    }
}
