import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';

export default class extends Controller {
    static values = {
        url: String
    };

    to(e) {
        if (!this.urlValue) return;
        e.preventDefault();
        Turbo.visit(this.urlValue);
    }
}