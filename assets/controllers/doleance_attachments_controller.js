import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'dropzone', 'list', 'error', 'summary'];
    static values = {
        maxFile: Number,
        maxTotal: Number,
        maxCount: Number,
        allowed: Array,
    };

    connect() {
        this.selected = [];
        this.preventWindowDrop = (event) => event.preventDefault();

        window.addEventListener('dragover', this.preventWindowDrop);
        window.addEventListener('drop', this.preventWindowDrop);
    }

    disconnect() {
        window.removeEventListener('dragover', this.preventWindowDrop);
        window.removeEventListener('drop', this.preventWindowDrop);
        this.revokeBlobUrls();
    }

    openPicker() {
        this.inputTarget.click();
    }

    onKeydown(event) {
        if (event.target !== this.dropzoneTarget) {
            return;
        }

        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }

        event.preventDefault();
        this.openPicker();
    }

    onInputChange() {
        this.addFiles([...this.inputTarget.files]);
    }

    onDragEnter(event) {
        event.preventDefault();
        this.dropzoneTarget.classList.add('border-primary', 'bg-primary-subtle');
    }

    onDragOver(event) {
        event.preventDefault();
        this.dropzoneTarget.classList.add('border-primary', 'bg-primary-subtle');
    }

    onDragLeave(event) {
        event.preventDefault();
        this.dropzoneTarget.classList.remove(
            'border-primary',
            'bg-primary-subtle',
        );
    }

    onDrop(event) {
        event.preventDefault();
        this.dropzoneTarget.classList.remove(
            'border-primary',
            'bg-primary-subtle',
        );
        this.addFiles([...event.dataTransfer.files]);
    }

    addFiles(incoming) {
        const errors = [];
        let total = this.selected.reduce((sum, file) => sum + file.size, 0);

        for (const file of incoming) {
            if (this.selected.some((selected) => this.sameFile(selected, file))) {
                continue;
            }

            if (!this.allowedValue.includes(file.type)) {
                errors.push(
                    `« ${file.name} » : format non accepté (PDF, JPG ou PNG uniquement).`,
                );
            } else if (file.size > this.maxFileValue) {
                errors.push(
                    `« ${file.name} » fait ${this.formatSize(file.size)} : maximum ${this.formatSize(this.maxFileValue)} par fichier.`,
                );
            } else if (this.selected.length >= this.maxCountValue) {
                errors.push(
                    `Maximum ${this.maxCountValue} fichiers : « ${file.name} » n'a pas été ajouté.`,
                );
            } else if (total + file.size > this.maxTotalValue) {
                errors.push(
                    `« ${file.name} » dépasse la taille totale autorisée (${this.formatSize(this.maxTotalValue)}).`,
                );
            } else {
                this.selected.push(file);
                total += file.size;
            }
        }

        if (this.hasErrorTarget) {
            this.errorTarget.replaceChildren();

            errors.forEach((message) => {
                const element = document.createElement('div');
                element.textContent = message;
                this.errorTarget.appendChild(element);
            });
        }

        this.syncInput();
        this.renderFiles();
    }

    remove(event) {
        const index = Number.parseInt(event.currentTarget.dataset.index, 10);

        if (Number.isNaN(index)) {
            return;
        }

        this.selected.splice(index, 1);
        this.syncInput();
        this.renderFiles();
    }

    syncInput() {
        if (typeof DataTransfer === 'undefined') {
            return;
        }

        const transfer = new DataTransfer();

        this.selected.forEach((file) => transfer.items.add(file));
        this.inputTarget.files = transfer.files;
    }

    renderFiles() {
        if (!this.hasListTarget) {
            return;
        }

        this.revokeBlobUrls();
        this.listTarget.replaceChildren();

        this.selected.forEach((file, index) => {
            const item = document.createElement('li');
            item.className = 'list-group-item d-flex align-items-center gap-3';

            const info = document.createElement('div');
            info.className = 'flex-grow-1 text-truncate';

            const name = document.createElement('div');
            name.className = 'text-truncate fw-semibold';
            name.textContent = file.name;

            const size = document.createElement('div');
            size.className = 'text-muted small';
            size.textContent = this.formatSize(file.size);

            info.append(name, size);

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'btn btn-outline-danger btn-sm';
            removeButton.textContent = 'Retirer';
            removeButton.setAttribute('aria-label', `Retirer ${file.name}`);
            removeButton.dataset.action = 'doleance-attachments#remove';
            removeButton.dataset.index = index;

            item.append(this.createThumbnail(file), info, removeButton);
            this.listTarget.appendChild(item);
        });

        const total = this.selected.reduce((sum, file) => sum + file.size, 0);

        if (this.hasSummaryTarget) {
            this.summaryTarget.classList.toggle(
                'd-none',
                this.selected.length === 0,
            );
            this.summaryTarget.textContent = this.selected.length
                ? `${this.selected.length} fichier(s) sur ${this.maxCountValue} maximum, ${this.formatSize(total)} au total`
                : '';
        }
    }

    createThumbnail(file) {
        if (!file.type.startsWith('image/')) {
            const thumbnail = document.createElement('div');
            thumbnail.textContent = 'PDF';
            thumbnail.className =
                'rounded bg-danger-subtle text-danger fw-bold d-flex align-items-center justify-content-center';
            thumbnail.style.cssText =
                'width:48px;height:48px;font-size:.75rem;';

            return thumbnail;
        }

        const thumbnail = document.createElement('img');
        thumbnail.src = URL.createObjectURL(file);
        thumbnail.alt = '';
        thumbnail.dataset.blob = '1';
        thumbnail.className = 'rounded';
        thumbnail.style.cssText = 'width:48px;height:48px;object-fit:cover;';

        return thumbnail;
    }

    revokeBlobUrls() {
        if (!this.hasListTarget) {
            return;
        }

        this.listTarget.querySelectorAll('img[data-blob]').forEach((image) => {
            URL.revokeObjectURL(image.src);
        });
    }

    sameFile(first, second) {
        return (
            first.name === second.name &&
            first.size === second.size &&
            first.lastModified === second.lastModified
        );
    }

    formatSize(bytes) {
        return `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} Mo`;
    }
}
