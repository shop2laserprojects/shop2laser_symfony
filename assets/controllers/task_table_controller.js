import {Controller} from "@hotwired/stimulus";

/*
 * Handles:
 * 1) Sorting rows by column when <th> is clicked.
 * 2) Toggling & closing dropdown on outside click or ESC.
 */
export default class extends Controller {
    static targets = ["dropdown"];

    connect() {
        // Listen for clicks outside, and ESC key
        this._handleClickOutside = this.handleClickOutside.bind(this);
        this._handleEscape = this.handleEscape.bind(this);
        document.addEventListener("click", this._handleClickOutside);
        document.addEventListener("keydown", this._handleEscape);

        // Removed automatic client-side sorting since we now have proper server-side sorting
        // The initialSort() was conflicting with backend sorting
    }

    scheduleInitialSort() {
        // Use requestAnimationFrame to ensure all rendering is complete
        requestAnimationFrame(() => {
            // Then use a timeout to ensure other controllers have finished
            setTimeout(() => {
                this.tryInitialSort();
            }, 200);
        });
    }

    tryInitialSort() {
        // Try to sort immediately
        if (this.initialSort()) {
            return; // Success
        }

        // If that fails, try again after a longer delay
        setTimeout(() => {
            if (this.initialSort()) {
                return; // Success
            }

            // If still failing, try one more time with even longer delay
            setTimeout(() => {
                this.initialSort();
            }, 1000);
        }, 500);
    }

    disconnect() {
        document.removeEventListener("click", this._handleClickOutside);
        document.removeEventListener("keydown", this._handleEscape);
    }

    toggleDropdown(event) {
        // Identify the specific dropdown for this task
        const taskId = event.currentTarget.dataset.taskId;
        const dropdown = this.dropdownTargets.find(
            (el) => el.dataset.taskId === taskId
        );
        if (dropdown) {
            // Toggle .hidden for that dropdown only
            dropdown.classList.toggle("hidden");
        }
    }

    handleClickOutside(event) {
        // If you click outside any open dropdown => hide it
        this.dropdownTargets.forEach((dropdown) => {
            // If the click is not inside the dropdown & not on the toggle button
            if (
                !dropdown.contains(event.target) &&
                !event.target.closest("[data-action='click->task-table#toggleDropdown']")
            ) {
                dropdown.classList.add("hidden");
            }
        });
    }

    handleEscape(event) {
        // Close if ESC pressed
        if (event.key === "Escape") {
            this.dropdownTargets.forEach((dropdown) => {
                dropdown.classList.add("hidden");
            });
        }
    }

    initialSort() {
        // Find any column header that has data-sort-direction="desc" set (initial sort column)
        const initialSortHeader = this.element.querySelector('th[data-sort-direction="desc"]');
        if (!initialSortHeader) return false;

        const table = this.element.querySelector("tbody");
        if (!table) return false;

        // Get the column index for the initial sort column
        const columnIndex = Array.from(initialSortHeader.parentNode.children).indexOf(initialSortHeader);

        // Extract all rows (except possibly any "Keine Ergebnisse" row).
        const rows = Array.from(table.querySelectorAll("tr"));
        const validRows = rows.filter((row) => row.querySelector("td"));

        // If no valid rows found, return false to retry later
        if (validRows.length === 0) return false;

        // Sort by the initial column in descending order (newest first)
        validRows.sort((a, b) => {
            const aText = (a.children[columnIndex].innerText || "").trim();
            const bText = (b.children[columnIndex].innerText || "").trim();

            // Check if this looks like a date column
            const isDateColumn = this.isDateColumn(aText, bText);

            if (isDateColumn) {
                const parseDate = (dateStr) => {
                    if (!dateStr) return new Date(0);

                    // Handle German format: "dd.mm.yyyy H:i:s" or "dd.mm.yyyy"
                    if (dateStr.includes('.')) {
                        const [datePart, timePart] = dateStr.split(' ');
                        const parts = datePart.split('.');
                        if (parts.length === 3) {
                            const date = new Date(parts[2], parts[1] - 1, parts[0]);
                            if (timePart) {
                                const [hours, minutes, seconds] = timePart.split(':').map(Number);
                                date.setHours(hours || 0, minutes || 0, seconds || 0);
                            }
                            return date;
                        }
                    }

                    // Handle English format: "m/d/yy, h:mm AM/PM" or "m/d/yyyy, h:mm AM/PM"
                    if (dateStr.includes('/')) {
                        // Remove time part if present (after comma)
                        const datePart = dateStr.split(',')[0];
                        const parts = datePart.split('/');
                        if (parts.length === 3) {
                            let year = parseInt(parts[2]);
                            // Handle 2-digit years
                            if (year < 100) {
                                year += year < 50 ? 2000 : 1900;
                            }
                            return new Date(year, parseInt(parts[0]) - 1, parseInt(parts[1]));
                        }
                    }

                    // Handle English Intl format: "Jul 17, 2025, 1:03 PM"
                    const intlMatch = dateStr.match(/^([A-Za-z]{3})\s(\d{1,2}),\s(\d{4}),\s(\d{1,2}):(\d{1,2})\s(AM|PM)$/);
                    if (intlMatch) {
                        const [, monthStr, day, year, hour, minute, ampm] = intlMatch;
                        const monthMap = {
                            'Jan': 0, 'Feb': 1, 'Mar': 2, 'Apr': 3, 'May': 4, 'Jun': 5,
                            'Jul': 6, 'Aug': 7, 'Sep': 8, 'Oct': 9, 'Nov': 10, 'Dec': 11
                        };
                        let hour24 = parseInt(hour);
                        if (ampm === 'PM' && hour24 !== 12) hour24 += 12;
                        if (ampm === 'AM' && hour24 === 12) hour24 = 0;
                        
                        return new Date(parseInt(year), monthMap[monthStr], parseInt(day), hour24, parseInt(minute));
                    }

                    // Fallback to standard date parsing
                    return new Date(dateStr);
                };

                const aDate = parseDate(aText);
                const bDate = parseDate(bText);

                // Descending order (newest first)
                return bDate - aDate;
            }

            // For non-date columns, use string comparison in descending order
            if (aText < bText) return 1;
            if (aText > bText) return -1;
            return 0;
        });

        // Re-append them in sorted order
        validRows.forEach((row) => table.appendChild(row));

        return true; // Success
    }

    sort(event) {
        // Sorting logic: redirect to URL with sort parameters
        const header = event.currentTarget;

        // Figure out which column index was clicked
        const columnIndex = Array.from(header.parentNode.children).indexOf(header);

        // Task table mapping: ['', 'taskNumber', 'status', 'laser', 'grid', 'product', 'ctime']
        const sortFields = ['', 'taskNumber', 'status', 'laser', 'grid', 'product', 'ctime'];
        const sortBy = sortFields[columnIndex] || 'ctime';

        // Toggle sort direction: "asc" -> "desc", or undefined -> "asc"
        const currentDirection = header.dataset.sortDirection;
        const newDirection = currentDirection === "asc" ? "desc" : "asc";

        // Build new URL with sort parameters
        const url = new URL(window.location);
        url.searchParams.set('sort_by', sortBy);
        url.searchParams.set('sort_direction', newDirection);

        // Redirect to new URL
        window.location.href = url.toString();
    }

    sortClientSide(columnIndex, ascending) {
        // This method handles client-side sorting (used for initial sort)
        const table = this.element.querySelector("tbody");
        if (!table) return false;

        // Clear any existing sort indicators
        this.element.querySelectorAll('th span').forEach(span => {
            if (span.textContent === '↑' || span.textContent === '↓') {
                span.remove();
            }
        });

        // Remove "sortedby" from all headers
        this.element.querySelectorAll('th').forEach(th => th.classList.remove("sortedby"));

        // Add "sortedby" to the current header
        const headers = this.element.querySelectorAll('th');
        if (headers[columnIndex]) {
            headers[columnIndex].classList.add("sortedby");
            headers[columnIndex].dataset.sortDirection = ascending ? "asc" : "desc";

            // Add sort indicator
            const indicator = document.createElement('span');
            indicator.className = 'ml-1';
            indicator.textContent = ascending ? '↑' : '↓';
            headers[columnIndex].appendChild(indicator);
        }

        // Extract all rows (except possibly any "Keine Ergebnisse" row).
        const rows = Array.from(table.querySelectorAll("tr"));
        // If you want to skip empty or special rows, adjust this filter:
        const validRows = rows.filter((row) => row.querySelector("td"));

        // Sort the rows in place
        validRows.sort((a, b) => {
            const aText = (a.children[columnIndex].innerText || "").trim();
            const bText = (b.children[columnIndex].innerText || "").trim();

            // Check if this looks like a date column
            const isDateColumn = this.isDateColumn(aText, bText);

            if (isDateColumn) {
                const parseDate = (dateStr) => {
                    if (!dateStr) return new Date(0);

                    // Handle German format: "dd.mm.yyyy H:i:s" or "dd.mm.yyyy"
                    if (dateStr.includes('.')) {
                        const [datePart, timePart] = dateStr.split(' ');
                        const parts = datePart.split('.');
                        if (parts.length === 3) {
                            const date = new Date(parts[2], parts[1] - 1, parts[0]);
                            if (timePart) {
                                const [hours, minutes, seconds] = timePart.split(':').map(Number);
                                date.setHours(hours || 0, minutes || 0, seconds || 0);
                            }
                            return date;
                        }
                    }

                    // Handle English format: "m/d/yy, h:mm AM/PM" or "m/d/yyyy, h:mm AM/PM"
                    if (dateStr.includes('/')) {
                        // Remove time part if present (after comma)
                        const datePart = dateStr.split(',')[0];
                        const parts = datePart.split('/');
                        if (parts.length === 3) {
                            let year = parseInt(parts[2]);
                            // Handle 2-digit years
                            if (year < 100) {
                                year += year < 50 ? 2000 : 1900;
                            }
                            return new Date(year, parseInt(parts[0]) - 1, parseInt(parts[1]));
                        }
                    }

                    // Handle English Intl format: "Jul 11, 2025, 3:45 PM"
                    const intlMatch = dateStr.match(/^([A-Za-z]{3})\s(\d{1,2}),\s(\d{4}),\s(\d{1,2}):(\d{1,2})\s(AM|PM)$/);
                    if (intlMatch) {
                        const [, monthStr, day, year, hour, minute, ampm] = intlMatch;
                        const monthMap = {
                            'Jan': 0, 'Feb': 1, 'Mar': 2, 'Apr': 3, 'May': 4, 'Jun': 5,
                            'Jul': 6, 'Aug': 7, 'Sep': 8, 'Oct': 9, 'Nov': 10, 'Dec': 11
                        };
                        let hour24 = parseInt(hour);
                        if (ampm === 'PM' && hour24 !== 12) hour24 += 12;
                        if (ampm === 'AM' && hour24 === 12) hour24 = 0;

                        return new Date(parseInt(year), monthMap[monthStr], parseInt(day), hour24, parseInt(minute));
                    }

                    // Fallback to standard date parsing
                    return new Date(dateStr);
                };

                const aDate = parseDate(aText);
                const bDate = parseDate(bText);

                if (aDate < bDate) return ascending ? -1 : 1;
                if (aDate > bDate) return ascending ? 1 : -1;
                return 0;
            }

            // Try to parse as float, else compare strings
            const aVal = parseFloat(aText.replace(",", ".")) || aText;
            const bVal = parseFloat(bText.replace(",", ".")) || bText;

            if (aVal < bVal) return ascending ? -1 : 1;
            if (aVal > bVal) return ascending ? 1 : -1;
            return 0;
        });

        // Re-append them in sorted order
        validRows.forEach((row) => table.appendChild(row));
    }

    // Helper method to detect if a column contains dates
    isDateColumn(textA, textB) {
        // German format: dd.mm.yyyy H:i:s or dd.mm.yyyy
        const germanPattern = /^\d{1,2}\.\d{1,2}\.\d{4}(\s\d{1,2}:\d{1,2}:\d{1,2})?$/;
        // English format: m/d/yy, h:mm AM/PM or m/d/yyyy, h:mm AM/PM
        const englishPattern = /^\d{1,2}\/\d{1,2}\/\d{2,4}(,\s\d{1,2}:\d{1,2}\s(AM|PM))?$/;
        // English Intl format: Jul 17, 2025, 1:03 PM
        const intlEnglishPattern = /^[A-Za-z]{3}\s\d{1,2},\s\d{4},\s\d{1,2}:\d{1,2}\s(AM|PM)$/;

        return germanPattern.test(textA) || germanPattern.test(textB) ||
            englishPattern.test(textA) || englishPattern.test(textB) ||
            intlEnglishPattern.test(textA) || intlEnglishPattern.test(textB);
    }
}
