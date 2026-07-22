import {Controller} from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["input", "error"]
    static values = {
        imperial: Boolean
    }

    removeTrailingZeros(number) {
        // Konvertiere zu String und entferne nachfolgende Nullen
        let str = number.toString();
        if (str.includes('.')) {
            str = str.replace(/\.?0+$/, '');
        }
        return str;
    }

    connect() {
        if (this.imperialValue) {
            this.inputTargets.forEach(originalInput => {
                this.setupImperialInput(originalInput);
            });
        }
        this.validate();
    }

    setupImperialInput(originalInput) {
        const mmValue = parseFloat(originalInput.value || "0");
        const inchValue = mmValue / 25.4;

        const inchInput = document.createElement("input");
        inchInput.type = "number";
        inchInput.step = "any";
        inchInput.className = originalInput.className;
        inchInput.value = this.removeTrailingZeros(inchValue);

        originalInput.type = "hidden";
        originalInput.parentNode.insertBefore(inchInput, originalInput);

        inchInput.addEventListener("input", () => {
            const newInch = parseFloat(inchInput.value || "0");
            const newMm = newInch * 25.4;
            originalInput.value = this.removeTrailingZeros(newMm);
            originalInput.dispatchEvent(new Event("input", {bubbles: true}));
        });

        const observer = new MutationObserver(() => {
            this.updateInchFromMm(originalInput, inchInput);
        });

        observer.observe(originalInput, {
            attributes: true,
            attributeFilter: ['value']
        });

        originalInput.addEventListener('input', () => {
            this.updateInchFromMm(originalInput, inchInput);
        });

        originalInput._inchInput = inchInput;
    }

    updateInchFromMm(mmInput, inchInput) {
        const mmValue = parseFloat(mmInput.value || "0");
        const inchValue = mmValue / 25.4;

        const currentInchValue = parseFloat(inchInput.value || "0");
        const newInchValue = inchValue;

        if (Math.abs(currentInchValue - newInchValue) > 0.0001) {
            inchInput.value = this.removeTrailingZeros(newInchValue);
        }
    }

    validate() {
        this.dispatch('validated');
    }
}