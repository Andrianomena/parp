import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['individual', 'organization', 'vip', 'employee', 'department'];

    connect() {
        this.refresh();
        this.element.addEventListener('change', () => this.refresh());
        this.element.addEventListener('click', () => this.refresh());
    }

    refresh() {
        const kind = this.value('[name$="[requesterKind]"]');
        this.toggle(this.hasIndividualTarget ? this.individualTarget : null, kind === 'individual');
        this.toggle(this.hasOrganizationTarget ? this.organizationTarget : null, kind === 'organization');
        this.showMode('[name$="[personMode]"]', '[data-when-mode]');
        this.showMode('[name$="[organizationMode]"]', '[data-when-organization]');
        this.showMode('[name$="[representativeMode]"]', '[data-when-representative]');
        this.element.querySelectorAll('.collection-item').forEach((item) => {
            const mode = item.querySelector('[name$="[mode]"]')?.value ?? 'existing';
            item.querySelectorAll('[data-when-participant]').forEach((block) => {
                block.hidden = block.dataset.whenParticipant !== mode;
            });
        });

        const recipient = this.value('[name$="[recipientType]"]');
        this.toggle(this.hasVipTarget ? this.vipTarget : null, recipient === 'vip');
        this.toggle(this.hasEmployeeTarget ? this.employeeTarget : null, recipient === 'employee');
        this.toggle(this.hasDepartmentTarget ? this.departmentTarget : null, recipient === 'department');
    }

    showMode(selector, blocks) {
        const mode = this.value(selector);
        this.element.querySelectorAll(blocks).forEach((block) => {
            block.hidden = block.dataset.whenMode !== mode
                && block.dataset.whenOrganization !== mode
                && block.dataset.whenRepresentative !== mode;
        });
    }

    value(selector) {
        return this.element.querySelector(selector)?.value ?? '';
    }

    toggle(element, visible) {
        if (element) {
            element.hidden = !visible;
        }
    }
}
