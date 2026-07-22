import {Controller} from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['createForm', 'modal', 'tokenDisplay', 'copyButton', 'closeModal', 'tokensList'];

    connect() {
        // Load existing tokens when controller connects
        this.loadTokens();
    }

    async submitForm(event) {
        event.preventDefault();

        const formData = new FormData(this.createFormTarget);
        const data = {
            name: formData.get('name'),
            rate_limit: parseInt(formData.get('rate_limit')),
            expiry_days: formData.get('expiry_days') ? parseInt(formData.get('expiry_days')) : null,
            ip_whitelist: formData.get('ip_whitelist') ? formData.get('ip_whitelist').split(',').map(ip => ip.trim()).filter(ip => ip) : null
        };

        try {
            const response = await fetch('/profile/api-tokens/create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(data)
            });

            const result = await response.json();

            if (response.ok) {
                // Show token in modal
                this.tokenDisplayTarget.textContent = result.token;
                this.modalTarget.classList.remove('hidden');

                // Reset form
                this.createFormTarget.reset();

                // Reload tokens list
                this.loadTokens();
            } else {
                alert('Error creating token: ' + (result.error || 'Unknown error'));
            }
        } catch (error) {
            alert('Network error: ' + error.message);
        }
    }

    copyToken() {
        navigator.clipboard.writeText(this.tokenDisplayTarget.textContent).then(() => {
            const originalText = this.copyButtonTarget.textContent;
            this.copyButtonTarget.textContent = '✅';
            setTimeout(() => {
                this.copyButtonTarget.textContent = originalText;
            }, 2000);
        });
    }

    closeModal() {
        this.modalTarget.classList.add('hidden');
    }

    async loadTokens() {
        try {
            const response = await fetch('/profile/api-tokens/list');
            const data = await response.json();

            if (response.ok) {
                this.renderTokens(data.tokens || []);
            } else {
                this.tokensListTarget.innerHTML = '<div class="text-red-500 text-center py-4">Error loading tokens</div>';
            }
        } catch (error) {
            this.tokensListTarget.innerHTML = '<div class="text-red-500 text-center py-4">Network error loading tokens</div>';
        }
    }

    renderTokens(tokens) {
        if (tokens.length === 0) {
            this.tokensListTarget.innerHTML = '<div class="text-gray-500 text-center py-8">No API tokens created yet</div>';
            return;
        }

        this.tokensListTarget.innerHTML = tokens.map(token => `
            <div class="bg-white border border-gray-200 rounded-lg p-4">
                <div class="flex items-center justify-between">
                    <div class="flex-1">
                        <h4 class="font-medium text-gray-900 d-flex gap-2 align-items-center mb-2">${this.escapeHtml(token.name)}
                        <span class="px-2 py-1 text-xs rounded-full ${token.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}">
                            ${token.is_active ? 'Active' : 'Inactive'}
                        </span>
                        </h4>
                        <div class="mt-1 text-sm text-gray-500 space-y-1">
                            <div>Created: ${new Date(token.created_at).toLocaleDateString()}</div>
                            <div>Rate limit: ${token.rate_limit} req/min</div>
                            <div>Last used: ${token.last_used_at ? new Date(token.last_used_at).toLocaleDateString() : 'Never'}</div>
                            ${token.expires_at ? `<div>Expires: ${new Date(token.expires_at).toLocaleDateString()}</div>` : ''}
                            ${token.ip_whitelist ? `<div>IP whitelist: ${token.ip_whitelist.join(', ')}</div>` : ''}
                        </div>
                    </div>
                    <div class="flex items-center space-x-2">
                        <div class="flex space-x-2">
                            ${token.is_active ? `
                                <button data-action="click->api-token#rotateToken" data-api-token-uuid-param="${token.uuid}" class="inline-flex items-center justify-center gap-2 whitespace-nowrap text-sm font-medium transition-colors focus:outline-none focus:ring-2 focus:ring-black-500 focus:ring-offset-2 disabled:opacity-50 border border-gray-300 bg-white text-blue-600 hover:border-blue-600 h-9 rounded-md px-3 relative z-10">
                                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free 7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M576 56L497 135C396.7 39 237.6 40.3 139 139C89 189 64 254.5 64 320L128 320C128 270.8 146.7 221.7 184.2 184.2C257.8 110.6 376.4 109.2 451.7 180.3L376 256L576 256L576 56zM188.3 459.7L264 384L64 384L64 584L143 505C243.3 601 402.4 599.7 501 501C551 451 576 385.4 576 320L512 320C512 369.2 493.3 418.3 455.8 455.8C382.2 529.4 263.6 530.8 188.3 459.7z"/></svg>
                                </button>
                            ` : ''}
                            <button data-action="click->api-token#deleteToken" data-api-token-uuid-param="${token.uuid}" type="button" title="Löschen"
                                class="inline-flex items-center justify-center gap-2 whitespace-nowrap text-sm font-medium transition-colors focus:outline-none focus:ring-2 focus:ring-black-500 focus:ring-offset-2 disabled:opacity-50 border border-gray-300 bg-white text-red-600 hover:border-red-600 h-9 rounded-md px-3 relative z-10 ${token.is_active ? 'ml-2' : ''}">
                                <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9.35 9.35" fill="none" stroke="currentColor" stroke-miterlimit="10" stroke-width="0.8">
                                    <path d="M1.33.85h6.69l.48.48v6.69l-.48.48H1.33l-.48-.48V1.33l.48-.48Z"></path>
                                    <g>
                                        <rect x="4.61" y="2.6" width=".13" height="4.15" transform="translate(-1.94 4.68) rotate(-45)"></rect>
                                        <rect x="4.61" y="2.6" width=".13" height="4.15" transform="translate(4.68 -1.94) rotate(45)"></rect>
                                    </g>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `).join('');
    }

    async rotateToken(event) {
        const uuid = event.currentTarget.dataset.apiTokenUuidParam;

        if (!confirm('Are you sure you want to rotate this token? The old token will be revoked and a new one generated.')) {
            return;
        }

        try {
            const response = await fetch(`/profile/api-tokens/${uuid}/rotate`, {
                method: 'POST'
            });

            if (response.ok) {
                const result = await response.json();
                this.tokenDisplayTarget.textContent = result.token;
                this.modalTarget.classList.remove('hidden');
                this.loadTokens();
            } else {
                const result = await response.json();
                alert('Error rotating token: ' + (result.error || 'Unknown error'));
            }
        } catch (error) {
            alert('Network error: ' + error.message);
        }
    }

    async deleteToken(event) {
        const uuid = event.currentTarget.dataset.apiTokenUuidParam;

        if (!confirm('Are you sure you want to delete this token? This action cannot be undone.')) {
            return;
        }

        try {
            const response = await fetch(`/profile/api-tokens/${uuid}`, {
                method: 'DELETE'
            });

            if (response.ok) {
                this.loadTokens();
            } else {
                const result = await response.json();
                alert('Error deleting token: ' + (result.error || 'Unknown error'));
            }
        } catch (error) {
            alert('Network error: ' + error.message);
        }
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}
