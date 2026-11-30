import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = [
        'step',
        'indicator',
        'prev',
        'next',
        'submit',
        'identityPanel',
        'identityError',
        'identityWarning',
        'personId',
    ];

    static values = {
        lookupUrl: String,
        registerUrl: String,
        csrfToken: String,
    };

    connect() {
        this.currentStep = 0;
        this.identityStatus = null; // null | 'found' | 'missing' | 'registered'
        this.identityBusy = false;
        this.onKeydown = this.onKeydown.bind(this);
        this.element.addEventListener('keydown', this.onKeydown);

        // Formulaire re-rendu après une erreur : on retrouve l'état de l'identité.
        if (this.hasPersonIdTarget && this.personIdTarget.value) {
            this.identityStatus = 'registered';
        } else if (
            this.hasIdentityPanelTarget &&
            !this.identityPanelTarget.classList.contains('d-none')
        ) {
            this.identityStatus = 'missing';
        }

        const firstInvalid = this.element.querySelector(
            '.is-invalid, .invalid-feedback, .form-error-message',
        );
        const invalidStep = firstInvalid?.closest(
            '[data-doleance-wizard-target="step"]',
        );
        const initialStep = invalidStep
            ? this.stepTargets.indexOf(invalidStep)
            : 0;

        this.show(initialStep === -1 ? 0 : initialStep);
    }

    disconnect() {
        this.element.removeEventListener('keydown', this.onKeydown);
    }

    next() {
        this.goTo(this.currentStep + 1);
    }

    previous() {
        this.goTo(this.currentStep - 1);
    }

    goToStep(event) {
        const target = Number.parseInt(event.currentTarget.dataset.goto, 10);

        if (!Number.isNaN(target)) {
            this.goTo(target);
        }
    }

    async goTo(target) {
        if (target <= this.currentStep) {
            this.show(target);
            return;
        }

        // L'étape identité doit être vérifiée côté serveur avant d'avancer.
        if (this.currentStep === 0 && !(await this.resolveIdentity())) {
            return;
        }

        for (let index = this.currentStep; index < target; index++) {
            this.show(index);

            if (!this.validateStep(index)) {
                return;
            }
        }

        this.show(target);
    }

    show(index) {
        if (this.stepTargets.length === 0) {
            return;
        }

        this.currentStep = Math.min(
            Math.max(index, 0),
            this.stepTargets.length - 1,
        );

        this.stepTargets.forEach((step, stepIndex) => {
            step.classList.toggle('d-none', stepIndex !== this.currentStep);
        });

        this.indicatorTargets.forEach((indicator, indicatorIndex) => {
            const current = indicatorIndex === this.currentStep;

            indicator.classList.toggle('is-current', current);
            indicator.classList.toggle('is-complete', indicatorIndex < this.currentStep);

            if (current) {
                indicator.setAttribute('aria-current', 'step');
            } else {
                indicator.removeAttribute('aria-current');
            }
        });

        if (this.hasPrevTarget) {
            this.prevTarget.classList.toggle('invisible', this.currentStep === 0);
        }

        if (this.hasNextTarget) {
            this.nextTarget.classList.toggle(
                'd-none',
                this.currentStep === this.stepTargets.length - 1,
            );
        }

        if (this.hasSubmitTarget) {
            this.submitTarget.classList.toggle(
                'd-none',
                this.currentStep !== this.stepTargets.length - 1,
            );
        }

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    validateStep(index) {
        const step = this.stepTargets[index];

        if (!step) {
            return true;
        }

        for (const field of step.querySelectorAll('input, textarea, select')) {
            if (!field.checkValidity()) {
                field.reportValidity();
                return false;
            }
        }

        return true;
    }

    onKeydown(event) {
        if (event.key !== 'Enter' || event.target.tagName === 'TEXTAREA') {
            return;
        }

        event.preventDefault();

        if (this.currentStep < this.stepTargets.length - 1) {
            this.next();
        }
    }

    // --- Identité ---------------------------------------------------------

    invalidateIdentity(event) {
        const field = event.target;

        if (!['INPUT', 'SELECT', 'TEXTAREA'].includes(field.tagName)) {
            return;
        }

        if (field.type === 'hidden') {
            return;
        }

        if (field.dataset.doleanceIdentityLookup !== undefined) {
            // Le nom ou le numéro a changé : la vérification précédente est caduque.
            this.identityStatus = null;
            this.setPersonId(null);
        } else if (this.identityStatus === 'registered') {
            // Les détails ont changé après la création : on les renverra.
            this.identityStatus = 'missing';
        }

        field.classList.remove('is-invalid');
        this.hideIdentityError();
        this.hideIdentityWarning();
    }

    async resolveIdentity() {
        if (this.identityBusy) {
            return false;
        }

        if (
            this.identityStatus === 'found' ||
            this.identityStatus === 'registered'
        ) {
            return true;
        }

        if (!this.validateStep(0)) {
            return false;
        }

        if (this.identityStatus === 'missing') {
            return this.registerIdentity();
        }

        return this.lookupIdentity();
    }

    async lookupIdentity() {
        this.setBusy(true);

        try {
            const response = await this.post(this.lookupUrlValue, {
                lastName: this.lookupFieldValue('lastName'),
                identityDocumentNumber: this.lookupFieldValue(
                    'identityDocumentNumber',
                ),
            });
            const data = await this.readJson(response);

            if (response.status === 429) {
                this.showIdentityError(
                    data.message ||
                        'Trop de tentatives. Merci de patienter avant de réessayer.',
                );
                return false;
            }

            if (!response.ok) {
                this.showIdentityError(
                    data.message ||
                        'La vérification a échoué. Vérifiez vos informations et réessayez.',
                );
                return false;
            }

            if (data.status === 'found') {
                this.identityStatus = 'found';
                this.setPersonId(data.personId);
                this.hideIdentityPanel();
                this.hideIdentityError();
                this.hideIdentityWarning();
                return true;
            }

            if (data.status === 'missing') {
                this.identityStatus = 'missing';
                this.showIdentityPanel();
                this.hideIdentityError();
                return false;
            }

            this.identityStatus = null;
            this.showIdentityError(
                data.message ||
                    'Vérifiez votre nom et votre numéro de pièce d’identité.',
            );
            return false;
        } catch (error) {
            this.showIdentityError(
                'Impossible de vérifier vos informations pour le moment. Réessayez.',
            );
            return false;
        } finally {
            this.setBusy(false);
        }
    }

    async registerIdentity() {
        this.setBusy(true);

        try {
            const response = await this.post(
                this.registerUrlValue,
                this.identityPayload(),
            );
            const data = await this.readJson(response);

            if (response.status === 429) {
                this.showIdentityError(
                    data.message ||
                        'Trop de tentatives. Merci de patienter avant de réessayer.',
                );
                return false;
            }

            if (!response.ok) {
                if (data.status === 'conflict') {
                    this.highlightConflictField(data.field);
                }

                this.showIdentityError(
                    data.message ||
                        data.detail ||
                        'Vérifiez les informations saisies.',
                );
                return false;
            }

            if (data.status === 'saved' || data.status === 'found') {
                this.identityStatus = 'registered';
                this.setPersonId(data.personId);
                this.hideIdentityError();
                this.showIdentityWarnings(data.warnings);
                return true;
            }

            this.showIdentityError(
                data.message || 'Vérifiez les informations saisies.',
            );
            return false;
        } catch (error) {
            this.showIdentityError(
                'Impossible d’enregistrer vos informations pour le moment. Réessayez.',
            );
            return false;
        } finally {
            this.setBusy(false);
        }
    }

    identityPayload() {
        const payload = {};
        const formName = this.element.getAttribute('name') || 'doleance';

        for (const field of this.element.querySelectorAll(
            `[name^="${formName}[identity]"]`,
        )) {
            if (field.type === 'hidden' || field.disabled) {
                continue;
            }

            const match = field.name.match(/\[([^\]]+)\]$/);

            if (!match) {
                continue;
            }

            payload[match[1]] =
                field.type === 'checkbox'
                    ? field.checked
                        ? field.value
                        : null
                    : field.value === ''
                      ? null
                      : field.value;
        }

        return payload;
    }

    async post(url, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                ...payload,
                _token: this.csrfTokenValue,
            }),
        });
    }

    async readJson(response) {
        try {
            return await response.json();
        } catch (error) {
            return {};
        }
    }

    lookupFieldValue(name) {
        const field = this.element.querySelector(
            `[data-doleance-identity-lookup="${name}"]`,
        );

        return field?.value?.trim() ?? '';
    }

    setBusy(busy) {
        this.identityBusy = busy;

        if (!this.hasNextTarget) {
            return;
        }

        this.nextTarget.disabled = busy;

        if (busy) {
            this.nextTarget.dataset.originalLabel ??=
                this.nextTarget.textContent.trim();
            this.nextTarget.textContent = 'Vérification…';
        } else if (this.nextTarget.dataset.originalLabel) {
            this.nextTarget.textContent = this.nextTarget.dataset.originalLabel;
        }
    }

    setPersonId(id) {
        if (this.hasPersonIdTarget) {
            this.personIdTarget.value =
                id === null || id === undefined ? '' : String(id);
        }
    }

    showIdentityPanel() {
        if (this.hasIdentityPanelTarget) {
            this.identityPanelTarget.classList.remove('d-none');
        }
    }

    hideIdentityPanel() {
        if (this.hasIdentityPanelTarget) {
            this.identityPanelTarget.classList.add('d-none');
        }
    }

    showIdentityError(message) {
        if (!this.hasIdentityErrorTarget) {
            return;
        }

        this.identityErrorTarget.textContent = message;
        this.identityErrorTarget.classList.remove('d-none');
    }

    hideIdentityError() {
        if (this.hasIdentityErrorTarget) {
            this.identityErrorTarget.textContent = '';
            this.identityErrorTarget.classList.add('d-none');
        }
    }

    /**
     * Affiche les avertissements non bloquants renvoyés par l'API, par exemple
     * un téléphone déjà utilisé qui n'a pas été enregistré.
     */
    showIdentityWarnings(warnings) {
        if (!this.hasIdentityWarningTarget) {
            return;
        }

        const messages = Array.isArray(warnings)
            ? warnings
                  .map((warning) => warning?.message)
                  .filter(
                      (message) =>
                          typeof message === 'string' && message !== '',
                  )
            : [];

        if (messages.length === 0) {
            this.hideIdentityWarning();
            return;
        }

        this.identityWarningTarget.replaceChildren(
            ...messages.map((message) => {
                const paragraph = document.createElement('p');
                paragraph.className = 'mb-0';
                paragraph.textContent = message;
                return paragraph;
            }),
        );
        this.identityWarningTarget.classList.remove('d-none');
    }

    hideIdentityWarning() {
        if (this.hasIdentityWarningTarget) {
            this.identityWarningTarget.replaceChildren();
            this.identityWarningTarget.classList.add('d-none');
        }
    }

    /**
     * Signale le champ en conflit (email déjà utilisé) renvoyé par l'API.
     */
    highlightConflictField(field) {
        if (typeof field !== 'string' || field === '') {
            return;
        }

        const input = this.element.querySelector(`[name$="[${field}]"]`);

        if (!input) {
            return;
        }

        input.classList.add('is-invalid');
        input.focus();
    }
}
