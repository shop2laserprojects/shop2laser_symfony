import {Controller} from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['colorInput', 'hexDisplay', 'speedInput', 'powerInput'];

    connect() {
        if (this.hasColorInputTarget && this.hasHexDisplayTarget) {
            // Set initial value
            this.updateHexDisplay();
        }

        // Validate initial values for speed and power
        this.validateSpeedInput();
        this.validatePowerInput();
    }

    updateHexDisplay() {
        if (this.hasColorInputTarget && this.hasHexDisplayTarget) {
            this.hexDisplayTarget.textContent = this.colorInputTarget.value.toUpperCase();
        }
    }

    validateSpeedInput() {
        if (this.hasSpeedInputTarget) {
            this.limitValueTo100(this.speedInputTarget);
        }
    }

    validatePowerInput() {
        if (this.hasPowerInputTarget) {
            this.limitValueTo100(this.powerInputTarget);
        }
    }

    limitValueTo100(inputElement) {
        let value = parseFloat(inputElement.value);

        // Wenn der Wert über 100 ist, auf 100 begrenzen
        if (value > 100) {
            inputElement.value = '100';
        }

        // Negative Werte auf 0 setzen
        if (value < 0) {
            inputElement.value = '0';
        }

        // NaN-Werte behandeln (leere Eingabe ist erlaubt)
        if (isNaN(value) && inputElement.value !== '') {
            inputElement.value = '0';
        }
    }
}
