import {Controller} from "@hotwired/stimulus";

export default class extends Controller {
    static targets = ["grid", "positionsContainer", "checkedCounter"];

    connect() {
        this.updatePositionCounts();
        this.fetchOrderPositions();
        this.updateCheckedCounter();
    }

    async updatePositionCounts() {
        try {
            const response = await fetch('/order-positions/count');
            if (!response.ok) throw new Error('Network response was not ok');
            const counts = await response.json();

            const select = this.gridTarget;
            Array.from(select.options).forEach(option => {
                if (option.value) {
                    const count = parseInt(counts[option.value] || 0);
                    const originalText = option.textContent.split('(')[0].trim();
                    option.textContent = `${originalText} (${count})`;
                }
            });
        } catch (error) {
            console.error('Fehler beim Laden der Positions-Anzahl:', error);
        }
    }

    formatDate(value) {
        if (!value) return "";
        const d = new Date(value);
        if (isNaN(d.getTime())) return "";
        return d.toLocaleString('de-DE', {
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit'
        });
    }

    toTimestamp(value) {
        if (!value) return Number.MAX_SAFE_INTEGER;
        const d = new Date(value);
        return isNaN(d.getTime()) ? Number.MAX_SAFE_INTEGER : d.getTime();
    }

    fetchOrderPositions() {
        let gridId = this.gridTarget.value;
        if (!gridId) return;
        const selectAllCheckbox = document.querySelector("[data-action='change->order-positions#selectAll']");
        selectAllCheckbox.disabled = true;
        selectAllCheckbox.checked = false;

        fetch(`/order-positions/${gridId}`)
            .then(response => response.json())
            .then(data => {
                // Nach Order-Datum sortieren: ältestes zuerst
                data.sort((a, b) => {
                    const ta = this.toTimestamp(a.order_ctime || a.orderCreatedAt || a.date || a.created_at);
                    const tb = this.toTimestamp(b.order_ctime || b.orderCreatedAt || b.date || b.created_at);
                    return ta - tb;
                });

                this.positionsContainerTarget.innerHTML = "";
                data.forEach(position => {
                    const productName = position.product_name || '';
                    const orderId = position.order_id || '';
                    const customerName = `${position.firstname || ''} ${position.lastname || ''}`.trim();

                    // Bestelldatum verwenden (von der Order-Ebene)
                    const dateRaw = position.order_ctime || position.orderCreatedAt || position.date || position.created_at || null;
                    const dateFormatted = this.formatDate(dateRaw);

                    const row = document.createElement("tr");
                    row.className = "border-b hover:bg-gray-50";

                    row.innerHTML = `
                        <td class="py-1 px-4">
                            <input type="checkbox"
                                   name="order_positions[]"
                                   value="${position.uuid}"
                                   class="order-position"
                                   data-action="change->order-positions#onCheckboxChange">
                        </td>
                        <td class="py-1 px-4">${dateFormatted}</td>
                        <td class="py-1 px-4">${productName}</td>
                        <td class="py-1 px-4">${orderId} ${customerName}</td>
                    `;

                    this.positionsContainerTarget.appendChild(row);
                });

                const checkboxes = this.positionsContainerTarget.querySelectorAll(".order-position");
                if (checkboxes.length > 0) {
                    selectAllCheckbox.disabled = false;
                    selectAllCheckbox.checked = true;
                    checkboxes.forEach(checkbox => { checkbox.checked = true; });
                } else {
                    selectAllCheckbox.disabled = true;
                    selectAllCheckbox.checked = false;
                }

                this.updateCheckedCounter();
            })
            .catch(() => {
                this.updateCheckedCounter();
            });
    }

    changeGrid() {
        this.fetchOrderPositions();
        this.updatePositionCounts();
    }

    selectAll(event) {
        const checkboxes = this.positionsContainerTarget.querySelectorAll(".order-position");
        checkboxes.forEach(checkbox => { checkbox.checked = event.target.checked; });
        this.updateCheckedCounter();
    }

    onCheckboxChange() {
        this.updateCheckedCounter();

        const selectAllCheckbox = document.querySelector("[data-action='change->order-positions#selectAll']");
        const checkboxes = this.positionsContainerTarget.querySelectorAll(".order-position");
        const total = checkboxes.length;
        const checked = this.positionsContainerTarget.querySelectorAll(".order-position:checked").length;

        if (total === 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
            return;
        }

        if (checked === 0) {
            selectAllCheckbox.checked = false;
            selectAllCheckbox.indeterminate = false;
        } else if (checked === total) {
            selectAllCheckbox.checked = true;
            selectAllCheckbox.indeterminate = false;
        } else {
            selectAllCheckbox.indeterminate = true;
        }
    }

    updateCheckedCounter() {
        const checked = this.positionsContainerTarget.querySelectorAll(".order-position:checked").length;
        if (this.hasCheckedCounterTarget) {
            this.checkedCounterTarget.textContent = String(checked);
        }
    }

    validateForm(event) {
        const checkboxes = this.positionsContainerTarget.querySelectorAll(".order-position");
        const checkedCheckboxes = Array.from(checkboxes).some(checkbox => checkbox.checked);

        if (!checkedCheckboxes) {
            event.preventDefault();
            event.stopPropagation();
            alert(window.Translations.order_positions.select_at_least_one);
            return false;
        }

        return true;
    }
}
