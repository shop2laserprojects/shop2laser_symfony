
import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        // Initiale Sortierung bei Verbindung des Controllers
        this.initialSort();
    }

    initialSort() {
        const initialSortHeader = this.element.querySelector('th[data-sort-direction]');
        if (!initialSortHeader) return;

        const table = this.element.querySelector("tbody");
        if (!table) return;

        const columnIndex = Array.from(initialSortHeader.parentNode.children).indexOf(initialSortHeader);
        const rows = Array.from(table.querySelectorAll("tr"));
        const validRows = rows.filter((row) => row.querySelector("td"));

        validRows.sort((a, b) => {
            const aText = (a.children[columnIndex].innerText || "").trim().toLowerCase();
            const bText = (b.children[columnIndex].innerText || "").trim().toLowerCase();

            return aText.localeCompare(bText, 'de');
        });

        validRows.forEach((row) => table.appendChild(row));
    }

    sort(event) {
        const header = event.currentTarget;
        const table = this.element.querySelector("tbody");
        if (!table) return;

        const columnIndex = Array.from(header.parentNode.children).indexOf(header);
        const currentDirection = header.getAttribute('data-sort-direction') || 'asc';
        const newDirection = currentDirection === 'asc' ? 'desc' : 'asc';

        // Alle anderen Spalten zurücksetzen
        this.element.querySelectorAll('th').forEach(th => {
            if (th !== header) {
                th.removeAttribute('data-sort-direction');
                const indicator = th.querySelector('.sort-indicator');
                if (indicator) {
                    indicator.remove();
                }
            }
        });

        // Sortierrichtung aktualisieren
        header.setAttribute('data-sort-direction', newDirection);

        // Sortierindikator aktualisieren oder hinzufügen
        let indicator = header.querySelector('.sort-indicator');
        if (!indicator) {
            indicator = document.createElement('span');
            indicator.classList.add('sort-indicator', 'ml-1');
            header.appendChild(indicator);
        }
        indicator.textContent = newDirection === 'asc' ? '↑' : '↓';

        const rows = Array.from(table.querySelectorAll("tr"));
        const validRows = rows.filter((row) => row.querySelector("td"));

        validRows.sort((a, b) => {
            const aText = (a.children[columnIndex].innerText || "").trim().toLowerCase();
            const bText = (b.children[columnIndex].innerText || "").trim().toLowerCase();

            const modifier = newDirection === 'asc' ? 1 : -1;
            return aText.localeCompare(bText, 'de') * modifier;
        });

        validRows.forEach((row) => table.appendChild(row));
    }
}