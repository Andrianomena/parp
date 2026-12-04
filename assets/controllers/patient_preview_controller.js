import { Controller } from '@hotwired/stimulus';

// Affiche le dossier du patient dans le panneau latéral dès qu'un patient est choisi dans le formulaire.
// Le champ patient (Tom Select) déclenche un événement « change » natif qui remonte jusqu'au formulaire.
export default class extends Controller {
  static targets = ['panel'];
  static values = { url: String };

  disconnect() {
    this.controller?.abort();
  }

  async change(event) {
    const field = event.target;
    if (!field.name || !field.name.endsWith('[patient]')) {
      return;
    }

    this.controller?.abort();
    this.controller = new AbortController();
    this.panelTarget.classList.add('opacity-50');

    try {
      const response = await fetch(`${this.urlValue}?patient=${encodeURIComponent(field.value)}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal: this.controller.signal,
      });

      if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
      }

      this.panelTarget.innerHTML = await response.text();
    } catch (error) {
      if (error.name === 'AbortError') {
        return;
      }
      this.panelTarget.innerHTML =
        '<div class="alert alert-warning mb-0">Impossible de charger le dossier du patient. Rechargez la page puis réessayez.</div>';
    } finally {
      this.panelTarget.classList.remove('opacity-50');
    }
  }
}
