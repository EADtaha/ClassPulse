import { Controller } from '@hotwired/stimulus';

/**
 * Chart.js wrapper for competency radar & risk zone doughnut charts.
 */
export default class extends Controller {
    static values = {
        type: String,
        labels: Array,
        values: Array,
        colors: Array,
    };

    static targets = ['canvas'];

    connect() {
        this.tries = 0;
        this.renderWhenReady();
    }

    disconnect() {
        if (this.chart) {
            this.chart.destroy();
        }
    }

    renderWhenReady() {
        if (typeof window.Chart === 'undefined') {
            if (this.tries < 20) {
                this.tries += 1;
                setTimeout(() => this.renderWhenReady(), 150);
            }
            return;
        }

        const ctx = this.canvasTarget.getContext('2d');
        const type = this.typeValue || 'radar';

        if (type === 'radar') {
            this.chart = new window.Chart(ctx, {
                type: 'radar',
                data: {
                    labels: this.labelsValue || [],
                    datasets: [{
                        label: 'Maîtrise (%)',
                        data: this.valuesValue || [],
                        fill: true,
                        backgroundColor: 'rgba(59, 63, 140, 0.18)',
                        borderColor: '#3b3f8c',
                        pointBackgroundColor: '#3b3f8c',
                        pointBorderColor: '#fff',
                        borderWidth: 2,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        r: {
                            min: 0,
                            max: 100,
                            ticks: { stepSize: 20, backdropColor: 'transparent' },
                        },
                    },
                    plugins: { legend: { display: false } },
                },
            });
        } else {
            this.chart = new window.Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: this.labelsValue || [],
                    datasets: [{
                        data: this.valuesValue || [],
                        backgroundColor: this.colorsValue || ['#10b981', '#f59e0b', '#ef4444'],
                        borderWidth: 2,
                        borderColor: '#fff',
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '64%',
                    plugins: {
                        legend: { position: 'bottom' },
                    },
                },
            });
        }
    }
}
