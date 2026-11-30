import { Controller } from '@hotwired/stimulus';
import { Tab } from 'bootstrap';

// Mémorise l'onglet actif dans l'URL (#hash) et le restaure au chargement.
export default class extends Controller {
  connect() {
    const hash = window.location.hash.slice(1);
    const trigger = hash && this.element.querySelector(`[data-tab-memory-name="${CSS.escape(hash)}"]`);

    if (trigger && !trigger.classList.contains('active') && !this.hasServerActiveTab()) {
      Tab.getOrCreateInstance(trigger).show();
    }

    this.onShown = (event) => {
      const name = event.target.dataset.tabMemoryName;
      if (name) {
        history.replaceState(history.state, '', `#${name}`);
      }
    };
    this.element.addEventListener('shown.bs.tab', this.onShown);
  }

  disconnect() {
    this.element.removeEventListener('shown.bs.tab', this.onShown);
  }

  // Un onglet imposé par le serveur (ex. formulaire invalide) prime sur l'URL.
  hasServerActiveTab() {
    return this.element.dataset.tabMemoryForced === 'true';
  }
}
