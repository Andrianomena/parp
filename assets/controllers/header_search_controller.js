import { Controller } from '@hotwired/stimulus';
import { outsideClick } from './base/outside-click';

export default class extends Controller {
    static targets = ['toggle', 'input'];

    connect() {
        this.removeOutside = outsideClick(this.element, () => this.close());
        this.onKeydown = (event) => {
            if (event.key === 'Escape') {
                this.close();
            }
        };
        document.addEventListener('keydown', this.onKeydown);
    }

    disconnect() {
        if (this.removeOutside) {
            this.removeOutside();
        }
        document.removeEventListener('keydown', this.onKeydown);
    }

    toggle() {
        this.element.classList.toggle('is-open');
        this.sync(true);
    }

    close() {
        if (!this.element.classList.contains('is-open')) {
            return;
        }
        this.element.classList.remove('is-open');
        this.sync(false);
    }

    sync(focus) {
        const open = this.element.classList.contains('is-open');
        if (this.hasToggleTarget) {
            this.toggleTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
            this.toggleTarget.setAttribute('aria-label', open ? 'Fermer la recherche' : 'Rechercher');
        }
        if (open && focus && this.hasInputTarget && window.matchMedia('(max-width: 575.98px)').matches) {
            this.inputTarget.focus();
        }
    }
}
