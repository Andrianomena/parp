import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['toggle'];

    connect() {
        this.onKeydown = (event) => {
            if (event.key === 'Escape') {
                this.close();
            }
        };
        document.addEventListener('keydown', this.onKeydown);
    }

    disconnect() {
        document.removeEventListener('keydown', this.onKeydown);
    }

    toggle() {
        this.element.classList.toggle('sidebar-open');
        this.sync();
    }

    close() {
        this.element.classList.remove('sidebar-open');
        this.sync();
    }

    closeOnLink(event) {
        if (window.matchMedia('(max-width: 991.98px)').matches && event.target.closest('a[href]')) {
            this.close();
        }
    }

    sync() {
        if (!this.hasToggleTarget) {
            return;
        }

        const open = this.element.classList.contains('sidebar-open');
        this.toggleTarget.setAttribute('aria-expanded', open ? 'true' : 'false');
        this.toggleTarget.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
    }
}
