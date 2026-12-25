import { Controller } from '@hotwired/stimulus';

/**
 * Server-driven countdown timer for active quiz attempts.
 * Auto-submits the attempt form once remaining seconds reach 0.
 */
export default class extends Controller {
    static values = {
        remaining: Number,
    };

    static targets = ['display', 'form'];

    connect() {
        this.secondsLeft = Math.max(0, this.remainingValue || 0);
        this.render();
        this.timer = setInterval(() => this.tick(), 1000);
    }

    disconnect() {
        if (this.timer) {
            clearInterval(this.timer);
        }
    }

    tick() {
        this.secondsLeft -= 1;
        this.render();

        if (this.secondsLeft <= 0) {
            clearInterval(this.timer);
            if (this.hasFormTarget) {
                this.formTarget.submit();
            }
        }
    }

    render() {
        if (!this.hasDisplayTarget) return;
        const mins = Math.floor(Math.max(0, this.secondsLeft) / 60);
        const secs = Math.max(0, this.secondsLeft) % 60;
        const formatted = `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
        this.displayTarget.innerHTML = `<i class="bi bi-stopwatch me-1"></i>${formatted}`;

        if (this.secondsLeft <= 60) {
            this.displayTarget.classList.remove('bg-indigo-subtle', 'text-indigo');
            this.displayTarget.classList.add('bg-danger', 'text-white');
        }
    }
}
