import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

export default class extends Controller {
    static targets = ['step', 'indicator', 'progress', 'status', 'navigation', 'previous', 'next', 'submit', 'summary', 'summaryContainer'];

    async connect() {
        this.element.noValidate = true;
        this.navigationTarget.classList.remove('d-none');
        this.summaryContainerTarget.classList.remove('d-none');
        const invalid = this.element.querySelector('.is-invalid, .invalid-feedback');
        const step = invalid?.closest('[data-audience-wizard-target="step"]');
        this.show(Math.max(0, this.stepTargets.indexOf(step)));
        const component = await getComponent(this.element.closest('[data-controller~="live"]'));
        component.on('render:finished', () => this.show(this.index));
    }

    show(index) {
        this.index = index;
        this.stepTargets.forEach((step, i) => { step.hidden = i !== index; });
        this.indicatorTargets.forEach((indicator, i) => {
            indicator.classList.toggle('is-current', i === index);
            indicator.classList.toggle('is-complete', i < index);
            if (i === index) indicator.setAttribute('aria-current', 'step');
            else indicator.removeAttribute('aria-current');
        });
        this.progressTarget.style.width = `${(index + 1) * 100 / this.stepTargets.length}%`;
        this.statusTarget.textContent = `Étape ${index + 1} sur ${this.stepTargets.length}`;
        this.previousTarget.classList.toggle('d-none', index === 0);
        this.nextTarget.classList.toggle('d-none', index === this.stepTargets.length - 1);
        this.submitTarget.classList.toggle('d-none', index !== this.stepTargets.length - 1);
        if (index === this.stepTargets.length - 1) this.updateSummary();
    }

    validate(index) {
        const attachments = this.element.querySelector('[name$="[attachments][]"]');
        const files = Array.from(attachments.files);
        attachments.setCustomValidity(files.length > 5 ? 'Vous pouvez joindre au maximum 5 fichiers.' : files.some(file => file.size > 5000000) ? 'Chaque fichier doit faire au maximum 5 Mo.' : '');
        for (const field of this.stepTargets[index].querySelectorAll('input, select, textarea')) {
            if (!field.checkValidity()) {
                this.show(index);
                field.reportValidity();
                return false;
            }
        }
        return true;
    }

    next() {
        if (this.validate(this.index)) this.show(Math.min(this.index + 1, this.stepTargets.length - 1));
    }

    previous() {
        this.show(Math.max(0, this.index - 1));
    }

    submit(event) {
        if (this.index !== this.stepTargets.length - 1) {
            event.preventDefault();
            this.next();
            return;
        }
        for (let index = 0; index < this.stepTargets.length; index++) {
            if (!this.validate(index)) {
                event.preventDefault();
                return;
            }
        }
    }

    updateSummary() {
        this.summaryTarget.replaceChildren();
        const fields = [
            ['Demandeur', 'identity][lastName'],
            ['Prénom(s)', 'identity][firstName'],
            ['Type de pièce', 'identity][identityDocumentType'],
            ['Numéro de pièce', 'identity][identityDocumentNumber'],
            ['E-mail', 'identity][email'],
            ['Téléphone', 'identity][phone'],
            ['Nature', 'requesterKind'],
            ['Organisation', 'organization'],
            ['Participants', 'numberOfPeople'],
            ['Objet', 'subject'],
            ['Catégorie', 'category'],
            ['Description', 'description'],
            ['Type de destinataire', 'recipientType'],
            ['Département', 'recipientDepartment'],
            ['VIP', 'recipientVip'],
            ['Date souhaitée', 'requestedDate'],
            ['Pièces jointes', 'attachments'],
        ];
        for (const [label, name] of fields) {
            const field = this.element.querySelector(`[name$="[${name}]"], [name$="[${name}][]"]`);
            if (!field) continue;
            let value = field.value;
            if (field.type === 'file') value = Array.from(field.files, file => file.name).join(', ');
            else if (field.tagName === 'SELECT') value = field.selectedOptions[0]?.textContent || '';
            const term = document.createElement('dt');
            term.className = 'col-sm-4';
            term.textContent = label;
            const detail = document.createElement('dd');
            detail.className = 'col-sm-8';
            detail.textContent = value || '—';
            this.summaryTarget.append(term, detail);
        }
    }
}
