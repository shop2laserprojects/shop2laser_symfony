import {Controller} from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['token'];

    connect() {
        this.nameCheck = /^[-_a-zA-Z0-9]{4,22}$/;
        this.tokenCheck = /^[-_/+a-zA-Z0-9]{24,}$/;

        // Initialize the CSRF token
        this.initializeCsrfToken();

        // Listen for form submissions
        this.element.closest('form')?.addEventListener('submit', this.handleSubmit.bind(this));

        // Listen for Turbo events
        document.addEventListener('turbo:submit-start', this.handleTurboSubmitStart.bind(this));
        document.addEventListener('turbo:submit-end', this.handleTurboSubmitEnd.bind(this));
    }

    disconnect() {
        document.removeEventListener('turbo:submit-start', this.handleTurboSubmitStart.bind(this));
        document.removeEventListener('turbo:submit-end', this.handleTurboSubmitEnd.bind(this));
    }

    initializeCsrfToken() {
        const csrfField = this.element;
        const csrfToken = csrfField.value;

        // If the token is just a placeholder, generate a real one
        if (csrfToken === 'csrf-token' || !this.tokenCheck.test(csrfToken)) {
            const newToken = btoa(String.fromCharCode.apply(null, (window.crypto || window.msCrypto).getRandomValues(new Uint8Array(18))));
            csrfField.value = newToken;

            // Set cookie name as the original token value if it passes nameCheck
            if (this.nameCheck.test(csrfToken)) {
                csrfField.setAttribute('data-csrf-protection-cookie-value', csrfToken);
            }
        }
    }

    handleSubmit(event) {
        const csrfField = event.target.querySelector('input[data-controller="csrf-protection"], input[name="_csrf_token"]');

        if (!csrfField) {
            return;
        }

        const csrfCookie = csrfField.getAttribute('data-csrf-protection-cookie-value');
        const csrfToken = csrfField.value;

        if (!csrfCookie && this.nameCheck.test(csrfToken)) {
            csrfField.setAttribute('data-csrf-protection-cookie-value', csrfToken);
            csrfField.value = btoa(String.fromCharCode.apply(null, (window.crypto || window.msCrypto).getRandomValues(new Uint8Array(18))));
        }

        if (csrfCookie && this.tokenCheck.test(csrfField.value)) {
            const cookie = csrfCookie + '_' + csrfField.value + '=' + csrfCookie + '; path=/; samesite=strict';
            document.cookie = window.location.protocol === 'https:' ? '__Host-' + cookie + '; secure' : cookie;
        }
    }

    handleTurboSubmitStart(event) {
        const csrfField = event.detail.formSubmission.formElement.querySelector('input[data-controller="csrf-protection"], input[name="_csrf_token"]');

        if (!csrfField) {
            return;
        }

        const csrfCookie = csrfField.getAttribute('data-csrf-protection-cookie-value');

        if (this.tokenCheck.test(csrfField.value) && this.nameCheck.test(csrfCookie)) {
            event.detail.formSubmission.fetchRequest.headers[csrfCookie] = csrfField.value;
        }
    }

    handleTurboSubmitEnd(event) {
        const csrfField = event.detail.formSubmission.formElement.querySelector('input[data-controller="csrf-protection"], input[name="_csrf_token"]');

        if (!csrfField) {
            return;
        }

        const csrfCookie = csrfField.getAttribute('data-csrf-protection-cookie-value');

        if (this.tokenCheck.test(csrfField.value) && this.nameCheck.test(csrfCookie)) {
            const cookie = csrfCookie + '_' + csrfField.value + '=0; path=/; samesite=strict; max-age=0';
            document.cookie = window.location.protocol === 'https:' ? '__Host-' + cookie + '; secure' : cookie;
        }
    }
}
