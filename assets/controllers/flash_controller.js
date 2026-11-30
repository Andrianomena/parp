import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['progress'];

    connect() {
        this.duration = 15000;

        this.remaining = this.duration;
        this.startTime = null;
        this.timeout = null;
        this.isPaused = false;
        this.isClosing = false;
        
        this.progressTarget.style.width = '100%';
        
        requestAnimationFrame(() => {
            this.start();
        });
    }

    start() {
        if (this.isClosing) {
            return;
        }

        this.isPaused = false;
        this.startTime = performance.now();

        this.progressTarget.style.transition =
            `width ${this.remaining}ms linear`;

        requestAnimationFrame(() => {
            this.progressTarget.style.width = '0%';
        });

        this.timeout = setTimeout(() => {
            this.close();
        }, this.remaining);
    }

    pause() {
        if (this.isPaused || this.isClosing) {
            return;
        }

        this.isPaused = true;
        const elapsed = performance.now() - this.startTime;

        this.remaining = Math.max(
            0,
            this.remaining - elapsed
        );

        clearTimeout(this.timeout);
        const currentWidth =
            this.progressTarget.getBoundingClientRect().width;

        const parentWidth =
            this.progressTarget.parentElement.getBoundingClientRect().width;

        const percentage =
            (currentWidth / parentWidth) * 100;
            
        this.progressTarget.style.transition = 'none';
        this.progressTarget.style.width = `${percentage}%`;
    }

    resume() {
        if (!this.isPaused || this.isClosing) {
            return;
        }
        if (this.remaining <= 0) {
            this.close();
            return;
        }
        this.start();
    }

    close() {
        if (this.isClosing) {
            return;
        }
        this.isClosing = true;
        clearTimeout(this.timeout);
        this.element.classList.add('is-closing');
        setTimeout(() => {
            this.element.remove();
        }, 300);
    }

    disconnect() {
        clearTimeout(this.timeout);
    }
}