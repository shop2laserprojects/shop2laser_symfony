import {Controller} from "@hotwired/stimulus";

export default class extends Controller {
    static values = {locale: String}

    connect() {
        // This controller is now mainly used to provide the locale value
        // The actual grouping logic is handled by the order_table_controller
    }
}
