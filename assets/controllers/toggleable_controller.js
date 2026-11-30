import { Controller } from '@hotwired/stimulus';
import { outsideClick } from './base/outside-click';
import * as Turbo from '@hotwired/turbo';

export default class extends Controller {
    static values = {
        autoClose: { type: Boolean, default: true },
        url: { type: String, default: "/" }
    };

    connect() {
        if (this.autoCloseValue) {
            this.removeOutside = outsideClick(this.element, () => this.close());
        }
    }

    disconnect() {
        if (this.removeOutside) this.removeOutside();
    }

    toggle() {
        this.element.classList.toggle('active');
    }

    open() {
        this.element.classList.add('active');
    }

    close() {
        this.element.classList.remove('active');
    }

    goTo(e) {
        e.preventDefault();
        if(this.hasUrlValue && this.urlValue.length > 0){
            this.close();
            Turbo.visit(this.urlValue);
        }
    }
}
