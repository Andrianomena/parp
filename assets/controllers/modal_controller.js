import { Controller } from '@hotwired/stimulus';
import { Modal } from 'bootstrap';

export default class extends Controller {
  static targets = ["modal", "link", "closer"];

  static values = {
    type: String
  };

  connect() {
    if (!this.hasModalTarget) {
      return;
    }

    this.bootstrapModal = new Modal(this.modalTarget);

    this.handleHidden = () => {
      this.onModalClosed();
    };

    this.modalTarget.addEventListener(
      "hidden.bs.modal",
      this.handleHidden
    );

    if (this.typeValue === 'auto') {
      this.bootstrapModal.show();
    }
  }

  disconnect() {
    if (this.modalTarget && this.handleHidden) {
      this.modalTarget.removeEventListener(
        "hidden.bs.modal",
        this.handleHidden
      );
    }

    if (this.bootstrapModal) {
      this.bootstrapModal.dispose();
      this.bootstrapModal = null;
    }
  }

  /**
   * Fermer le modal puis naviguer vers un autre contenu
   * dans le turbo-frame _modal.
   */
  navigate(e) {
    e.preventDefault();

    if (!this.hasModalTarget) {
      return;
    }

    const url = e.currentTarget.href;
    this.pendingUrl = url;

    // Le modal est déjà ouvert :
    // on le ferme proprement avant de charger le suivant.
    this.bootstrapModal.hide();
  }

  /**
   * Appelé après hidden.bs.modal
   */
  onModalClosed() {
    this.cleanupBackdrops();

    if (this.pendingUrl && this.hasLinkTarget) {
      const url = this.pendingUrl;
      this.pendingUrl = null;
      this.linkTarget.href = url;
      this.linkTarget.click();
      return;
    }

    // Fermeture normale du modal
    if (this.hasLinkTarget) {
      this.linkTarget.href = '';
      this.linkTarget.click();
    }
  }

  open(e) {
    e.preventDefault();

    if (!this.hasModalTarget) {
      return;
    }

    this.bootstrapModal.show();
  }

  close(e) {
    if (!this.hasModalTarget) {
      return;
    }

    if (e.detail.success && this.hasCloserTarget) {
      this.closerTarget.click();
    } else {
      this.bootstrapModal.hide();
    }
  }

  cleanupBackdrops() {
    document
      .querySelectorAll('.modal-backdrop')
      .forEach(backdrop => backdrop.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('padding-right');
    document.body.style.removeProperty('overflow');
  }
}