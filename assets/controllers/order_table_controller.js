import {Controller} from "@hotwired/stimulus";

/*
 * Handles Order table specific sorting and interactions
 */
export default class extends Controller {
    static targets = ["dropdown"];

    connect() {
        // Listen for clicks outside, and ESC key
        this._handleClickOutside = this.handleClickOutside.bind(this);
        this._handleEscape = this.handleEscape.bind(this);
        document.addEventListener("click", this._handleClickOutside);
        document.addEventListener("keydown", this._handleEscape);
    }

    disconnect() {
        document.removeEventListener("click", this._handleClickOutside);
        document.removeEventListener("keydown", this._handleEscape);
    }

    toggleDropdown(event) {
        // Identify the specific dropdown for this order
        const orderId = event.currentTarget.dataset.orderId;
        const dropdown = this.dropdownTargets.find(
            (el) => el.dataset.orderId === orderId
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
                !event.target.closest("[data-action='click->order-table#toggleDropdown']")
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

    sort(event) {
        // Sorting logic: redirect to URL with sort parameters
        const header = event.currentTarget;

        // Figure out which column index was clicked
        const columnIndex = Array.from(header.parentNode.children).indexOf(header);

        // Order table mapping: ['', 'status', 'orderId', 'firstname', 'channel', 'ctime']
        const sortFields = ['', 'status', 'orderId', 'firstname', 'channel', 'ctime'];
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
}
