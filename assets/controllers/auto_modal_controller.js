import { Controller } from '@hotwired/stimulus';
import { Modal } from 'bootstrap';

// Ouvre automatiquement la modale (ex. après un formulaire invalide).
export default class extends Controller {
  static values = { open: Boolean };

  connect() {
    this.modal = Modal.getOrCreateInstance(this.element);

    if (this.openValue) {
      this.modal.show();
    }
  }

  disconnect() {
    this.modal?.dispose();
    document.querySelectorAll('.modal-backdrop').forEach((backdrop) => backdrop.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('padding-right');
    document.body.style.removeProperty('overflow');
  }
}
