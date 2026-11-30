import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['items'];
    static values = {
        prototype: String,
        index: Number,
    };

    add() {
        const index = this.indexValue;
        this.indexValue = index + 1;

        const item = document.createElement('div');
        item.className = 'collection-item card card-body mb-3';
        item.innerHTML =
            this.prototypeValue.replace(/__name__/g, index) +
            '<button type="button" class="btn btn-outline-danger btn-sm align-self-end" data-action="doleance-collection#remove">Supprimer</button>';

        this.itemsTarget.appendChild(item);
    }

    remove(event) {
        event.currentTarget.closest('.collection-item')?.remove();
    }
}
