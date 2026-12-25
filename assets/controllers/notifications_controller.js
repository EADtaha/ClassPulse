import { Controller } from '@hotwired/stimulus';

/**
 * Real-time notification bell using Centrifugo WebSocket with automatic DB catch-up (F-45, F-48).
 * Gracefully degrades when Centrifugo is unavailable: DB remains source of truth.
 */
export default class extends Controller {
    static values = {
        tokenUrl: String,
        unreadUrl: String,
        wsUrl: String,
        readAllUrl: String,
        csrf: String,
    };

    static targets = ['badge', 'list', 'status'];

    connect() {
        this.loadUnread();
        this.initRealtime();
    }

    disconnect() {
        if (this.centrifuge) {
            this.centrifuge.disconnect();
        }
    }

    async loadUnread() {
        try {
            const response = await fetch(this.unreadUrlValue, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) return;
            const data = await response.json();
            this.renderBadge(data.count || 0);
            this.renderList(data.items || []);
        } catch {
            // Silent fail
        }
    }

    async initRealtime() {
        if (typeof window.Centrifuge === 'undefined' || !this.wsUrlValue) {
            this.setStatus('bg-secondary', 'Base');
            return;
        }

        try {
            const tokenResp = await fetch(this.tokenUrlValue);
            if (!tokenResp.ok) {
                this.setStatus('bg-secondary', 'Base');
                return;
            }
            const tokenData = await tokenResp.json();

            this.centrifuge = new window.Centrifuge(tokenData.wsUrl || this.wsUrlValue, {
                token: tokenData.token,
                getToken: async () => {
                    const r = await fetch(this.tokenUrlValue);
                    const d = await r.json();
                    return d.token;
                },
            });

            this.centrifuge.on('connected', () => {
                this.setStatus('bg-success', 'Connecté');
                // Catch-up unread notifications from DB after reconnect (F-48)
                this.loadUnread();
            });

            this.centrifuge.on('disconnected', () => {
                this.setStatus('bg-warning', 'Hors ligne');
            });

            const sub = this.centrifuge.newSubscription(tokenData.channel);
            sub.on('publication', (ctx) => {
                if (ctx && ctx.data) {
                    this.showToast(ctx.data);
                    this.loadUnread();
                }
            });
            sub.subscribe();
            this.centrifuge.connect();
        } catch {
            this.setStatus('bg-secondary', 'Base');
        }
    }

    async markAllRead() {
        try {
            await fetch(this.readAllUrlValue, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `_token=${encodeURIComponent(this.csrfValue)}`,
            });
            this.loadUnread();
        } catch {
            // Silent fail
        }
    }

    setStatus(dotClass, label) {
        if (!this.hasStatusTarget) return;
        this.statusTarget.innerHTML = `<span class="dot ${dotClass}"></span><span class="d-none d-sm-inline">${label}</span>`;
    }

    renderBadge(count) {
        if (!this.hasBadgeTarget) return;
        if (count > 0) {
            this.badgeTarget.textContent = count > 99 ? '99+' : String(count);
            this.badgeTarget.classList.remove('d-none');
        } else {
            this.badgeTarget.classList.add('d-none');
        }
    }

    renderList(items) {
        if (!this.hasListTarget) return;
        if (!items.length) {
            this.listTarget.innerHTML = '<div class="text-center text-muted small py-3">Aucune notification non lue</div>';
            return;
        }
        this.listTarget.innerHTML = items.map((n) => {
            const safeMsg = this.escapeHtml(n.message);
            const href = n.link && n.link.startsWith('/') ? n.link : '#';
            return `<a href="${href}" class="dropdown-item py-2 px-3 border-bottom text-wrap small">
                <div class="fw-medium">${safeMsg}</div>
                <div class="x-small text-muted mt-1">${this.formatDate(n.createdAt)}</div>
            </a>`;
        }).join('');
    }

    showToast(notification) {
        const container = document.getElementById('cpToastContainer');
        if (!container) return;

        const el = document.createElement('div');
        el.className = 'toast show align-items-center text-bg-dark border-0 shadow-lg';
        el.setAttribute('role', 'alert');
        el.innerHTML = `
            <div class="d-flex">
                <div class="toast-body small">
                    <i class="bi bi-bell-fill text-warning me-2"></i>${this.escapeHtml(notification.message || 'Nouvelle notification')}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" aria-label="Fermer"></button>
            </div>
        `;
        el.querySelector('button')?.addEventListener('click', () => el.remove());
        container.appendChild(el);
        setTimeout(() => el.remove(), 6000);
    }

    formatDate(iso) {
        try {
            return new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
        } catch {
            return '';
        }
    }

    escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }
}
