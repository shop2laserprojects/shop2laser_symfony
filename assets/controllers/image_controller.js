import {Controller} from "@hotwired/stimulus";

export default class extends Controller {
    static targets = [
        "previewImage",
        "fileInput"
    ];

    connect() {
        if (this.hasFileInputTarget) {
            this.fileInputTarget.addEventListener('change', this.previewImage.bind(this));
        }

        // Initiale Sortierung
        this.initialSort();

        // Event-Listener für Spaltenüberschriften
        this.element.querySelectorAll('th[data-sort-direction]').forEach(header => {
            header.addEventListener('click', () => this.sort(header));
        });


    }

    previewImage(event) {
        if (!this.hasPreviewImageTarget) return;

        const file = event.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = (e) => {
            this.previewImageTarget.src = e.target.result;
            this.previewImageTarget.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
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
            return aText.localeCompare(bText) * modifier;
        });

        validRows.forEach((row) => table.appendChild(row));
    }

    sort(header) {
        const table = this.element.querySelector("tbody");
        if (!table) return;

        const columnIndex = Array.from(header.parentNode.children).indexOf(header);
        const currentDirection = header.getAttribute('data-sort-direction');
        const newDirection = currentDirection === 'asc' ? 'desc' : 'asc';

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
            return aText.localeCompare(bText) * modifier;
        });

        validRows.forEach((row) => table.appendChild(row));
    }




}
