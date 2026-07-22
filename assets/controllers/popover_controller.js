import {Controller} from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ["panel"];

    connect() {
        // Close the popover when clicking outside
        document.addEventListener('click', this.handleOutsideClick.bind(this));
    }

    disconnect() {
        // Remove event listener when controller is disconnected
        document.removeEventListener('click', this.handleOutsideClick.bind(this));
    }

    toggle(event) {
        event.preventDefault();
        event.stopPropagation();

        if (this.panelTarget.classList.contains('hidden')) {
            this.show();
        } else {
            this.hide();
        }
    }

    show() {
        this.panelTarget.classList.remove('hidden');
    }

    hide() {
        this.panelTarget.classList.add('hidden');
    }

    handleOutsideClick(event) {
        // Only proceed if the popover is visible
        if (this.panelTarget.classList.contains('hidden')) {
            return;
        }

        // Check if the click was outside the controller element
        if (!this.element.contains(event.target)) {
            this.hide();
        }
    }
}
