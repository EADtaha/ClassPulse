import { Controller } from '@hotwired/stimulus';

/**
 * Saves each quiz answer immediately via HTTP POST JSON + CSRF token (CDC §6.3 F-28).
 */
export default class extends Controller {
    static values = {
        url: String,
        csrf: String,
    };

    static targets = ['saveStatus', 'counter'];

    async save(event) {
        const input = event.target;
        const questionId = parseInt(input.dataset.questionId, 10);
        if (!questionId) return;

        const group = this.element.querySelector(`[data-question-group="${questionId}"]`);
        const checkedInputs = group ? Array.from(group.querySelectorAll('input:checked')) : [];
        const answerIds = checkedInputs.map((el) => parseInt(el.value, 10));

        this.setStatus('Enregistrement…', 'text-muted');

        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': this.csrfValue,
                },
                body: JSON.stringify({
                    questionId,
                    answerIds,
                    _token: this.csrfValue,
                }),
            });

            const data = await response.json();
            if (!response.ok) {
                this.setStatus(data.error || 'Erreur de sauvegarde', 'text-danger');
                return;
            }

            if (data.answeredCount !== undefined && this.hasCounterTarget) {
                this.counterTarget.textContent = String(data.answeredCount);
            }

            if (data.saved) {
                this.setStatus('Enregistré ✓', 'text-success');
            } else if (data.expired || data.submitted) {
                this.setStatus('Temps écoulé', 'text-warning');
            }
        } catch {
            this.setStatus('Hors ligne — réessayez', 'text-danger');
        }
    }

    setStatus(text, colorClass) {
        if (!this.hasSaveStatusTarget) return;
        this.saveStatusTarget.textContent = text;
        this.saveStatusTarget.className = `badge bg-light border small ${colorClass}`;
    }
}
