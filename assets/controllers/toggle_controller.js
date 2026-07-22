// controllers/toggle_controller.js
import {Controller} from "@hotwired/stimulus";

export default class extends Controller {
    static targets = ["content", "icon"];

    toggle() {
        this.contentTarget.hidden = !this.contentTarget.hidden;
        this.iconTarget.classList.toggle("rotate-180");
    }
}