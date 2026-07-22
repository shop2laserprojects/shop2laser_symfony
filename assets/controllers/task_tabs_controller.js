import {Controller} from "@hotwired/stimulus";

export default class extends Controller {
    static targets = ["tab", "content"];

    connect() {
        // Standardmäßig die erste Seite anzeigen
        this.switchTab(0);
    }

    switchTab(event) {
        // Index oder Event-Objekt
        const index = typeof event === 'number' ? event : parseInt(event.currentTarget.dataset.index);

        // Alle Tabs und Inhalte zurücksetzen
        this.tabTargets.forEach((tab, i) => {
            if (i === index) {
                // Aktiven Tab hervorheben
                tab.classList.add('border-red-500', 'text-red-600', 'dark:text-red-500');
                tab.classList.remove('border-transparent', 'text-gray-500', 'hover:text-gray-700', 'dark:text-gray-400', 'dark:hover:text-gray-300');
            } else {
                // Inaktive Tabs
                tab.classList.remove('border-red-500', 'text-red-600', 'dark:text-red-500');
                tab.classList.add('border-transparent', 'text-gray-500', 'hover:text-gray-700', 'dark:text-gray-400', 'dark:hover:text-gray-300');
            }
        });

        // Inhalte ein-/ausblenden
        this.contentTargets.forEach((content, i) => {
            if (i === index) {
                content.classList.remove('hidden');
            } else {
                content.classList.add('hidden');
            }
        });
    }
}
