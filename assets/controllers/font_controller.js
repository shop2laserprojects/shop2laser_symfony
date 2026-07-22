
import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        "previewFont",
        "fileInput"
    ];

    connect() {
        if (this.hasFileInputTarget) {
            this.fileInputTarget.addEventListener('change', this.previewFont.bind(this));
        }

        // Initiale Sortierung
        this.initialSort();

        // Event-Listener für Spaltenüberschriften
        this.element.querySelectorAll('th[data-sort-direction]').forEach(header => {
            header.addEventListener('click', () => this.sort(header));
        });
    }

    initialSort() {
        const initialSortHeader = this.element.querySelector('th[data-sort-direction]');
        if (!initialSortHeader) return;

        const table = this.element.querySelector("tbody");
        if (!table) return;

        const columnIndex = Array.from(initialSortHeader.parentNode.children).indexOf(initialSortHeader);
        const direction = initialSortHeader.getAttribute('data-sort-direction');

        const rows = Array.from(table.querySelectorAll("tr"));
        const validRows = rows.filter((row) => row.querySelector("td"));

        validRows.sort((a, b) => {
            const aText = (a.children[columnIndex].innerText || "").trim().toLowerCase();
            const bText = (b.children[columnIndex].innerText || "").trim().toLowerCase();

            const modifier = direction === 'asc' ? 1 : -1;
            return aText.localeCompare(bText, 'de') * modifier;
        });

        validRows.forEach((row) => table.appendChild(row));
    }

    sort(header) {
        const table = this.element.querySelector("tbody");
        if (!table) return;

        const columnIndex = Array.from(header.parentNode.children).indexOf(header);
        const currentDirection = header.getAttribute('data-sort-direction');
        const newDirection = currentDirection === 'asc' ? 'desc' : 'asc';

        // Alle anderen Spalten zurücksetzen
        this.element.querySelectorAll('th[data-sort-direction]').forEach(th => {
            if (th !== header) {
                th.setAttribute('data-sort-direction', '');
                const indicator = th.querySelector('.sort-indicator');
                if (indicator) indicator.textContent = '';
            }
        });

        header.setAttribute('data-sort-direction', newDirection);

        const indicator = header.querySelector('.sort-indicator');
        if (indicator) {
            indicator.textContent = newDirection === 'asc' ? '↑' : '↓';
        }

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

    previewFont(event) {
        if (!this.haspreviewFontTarget) return;

        const file = event.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = (e) => {
            this.previewFontTarget.src = e.target.result;
            this.previewFontTarget.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
    }
}