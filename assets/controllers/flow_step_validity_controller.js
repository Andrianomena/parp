import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/*
 * Bloque l'avancement d'un formulaire en plusieurs étapes (FormFlow + Live)
 * tant qu'un champ de l'étape affichée est vide alors qu'il est obligatoire,
 * ou invalide (format d'e-mail, date hors limites, longueur...).
 *
 * Se pose sur le <form>. Les boutons « Suivant » / « Valider » sont ceux dont
 * data-live-button-param vaut "next" ou "finish". Le contrôle serveur reste
 * la référence : ce contrôleur n'évite que les allers-retours inutiles.
 *
 * Usage :
 *   data-controller="flow-step-validity"
 *   data-action="input->flow-step-validity#refresh change->flow-step-validity#touch
 *                focusout->flow-step-validity#touch submit->flow-step-validity#guard ..."
 */
export default class extends Controller {
    static values = {
        message: { type: String, default: 'Complétez correctement les champs obligatoires pour continuer.' },
    };

    async connect() {
        this.refresh();
        // Après chaque re-rendu Live (champ dépendant ajouté, changement d'étape),
        // le DOM est remplacé : on recalcule l'état des boutons.
        const root = this.element.closest('[data-controller~="live"]');
        if (root) {
            this.component = await getComponent(root);
            this.component.on('render:finished', () => this.refresh());
        }
    }

    /** Recalcule l'état des boutons d'avancement. */
    refresh() {
        const valid = this.fields().every((field) => field.checkValidity());
        for (const button of this.advanceButtons()) {
            button.disabled = !valid;
            button.setAttribute('aria-disabled', String(!valid));
            if (valid) {
                button.removeAttribute('title');
            } else {
                button.title = this.messageValue;
            }
        }
    }

    /** Marque un champ quitté ou modifié, puis recalcule. */
    touch(event) {
        const field = event.target;
        if (field instanceof HTMLElement && this.isCheckable(field)) {
            field.classList.toggle('is-invalid', !field.checkValidity());
        }
        this.refresh();
    }

    /** Empêche l'envoi par la touche Entrée tant que l'étape est invalide. */
    guard(event) {
        const invalid = this.fields().filter((field) => !field.checkValidity());
        if (invalid.length === 0) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        invalid.forEach((field) => field.classList.add('is-invalid'));
        invalid[0].focus();
    }

    fields() {
        return Array.from(this.element.querySelectorAll('input, select, textarea')).filter((field) => this.isCheckable(field));
    }

    isCheckable(field) {
        return field.willValidate && !field.disabled && field.type !== 'hidden' && field.offsetParent !== null;
    }

    advanceButtons() {
        return this.element.querySelectorAll('[data-live-button-param="next"], [data-live-button-param="finish"]');
    }
}
