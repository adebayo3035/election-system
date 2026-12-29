/* ============================================================
   ui.js — toasts, modals, confirm dialog, formatting helpers
   ============================================================ */

const UI = (() => {

    // ---- Toasts ----
    let toastContainer = null;
    function ensureToastContainer() {
        if (toastContainer) return toastContainer;
        toastContainer = document.createElement('div');
        toastContainer.className = 'toast-container';
        document.body.appendChild(toastContainer);
        return toastContainer;
    }

    function toast(message, type = 'info', timeout = 4000) {
        const el = document.createElement('div');
        el.className = `toast toast-${type}`;
        el.innerHTML = `
            <div class="flex-1">${escapeHtml(message)}</div>
            <button class="toast-close" aria-label="Close">×</button>
        `;
        el.querySelector('.toast-close').addEventListener('click', () => el.remove());
        ensureToastContainer().appendChild(el);
        if (timeout > 0) {
            setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 200); }, timeout);
        }
        return el;
    }

    // ---- Modal ----
    function modal({ title = '', body = '', footer = '', size = 'md', onClose = null }) {
        const backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop';
        backdrop.innerHTML = `
            <div class="modal ${size === 'lg' ? 'modal-lg' : ''}">
                <div class="modal-header">
                    <h3 class="modal-title">${escapeHtml(title)}</h3>
                    <button class="modal-close" aria-label="Close">×</button>
                </div>
                <div class="modal-body">${body}</div>
                ${footer ? `<div class="modal-footer">${footer}</div>` : ''}
            </div>
        `;
        const close = () => { backdrop.remove(); document.removeEventListener('keydown', escHandler); onClose && onClose(); };
        backdrop.querySelector('.modal-close').addEventListener('click', close);
        backdrop.addEventListener('click', (e) => { if (e.target === backdrop) close(); });
        const escHandler = (e) => { if (e.key === 'Escape') close(); };
        document.addEventListener('keydown', escHandler);
        document.body.appendChild(backdrop);
        return { el: backdrop, close, query: (s) => backdrop.querySelector(s) };
    }

    // ---- Confirm ----
    function confirm({ title = 'Are you sure?', message = '', confirmLabel = 'Confirm', cancelLabel = 'Cancel', danger = false }) {
        return new Promise((resolve) => {
            const m = modal({
                title,
                body: `<p style="margin:0;color:var(--text-muted);font-size:14px;">${escapeHtml(message)}</p>`,
                footer: `
                    <button class="btn btn-secondary" data-act="cancel">${escapeHtml(cancelLabel)}</button>
                    <button class="btn ${danger ? 'btn-danger' : ''}" data-act="confirm">${escapeHtml(confirmLabel)}</button>
                `,
                onClose: () => resolve(false),
            });
            m.query('[data-act="cancel"]').addEventListener('click', () => { m.close(); resolve(false); });
            m.query('[data-act="confirm"]').addEventListener('click', () => { resolve(true); m.close(); });
        });
    }

    // ---- Helpers ----
    function escapeHtml(s) {
        if (s === null || s === undefined) return '';
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatNumber(n) {
        if (n === null || n === undefined || isNaN(Number(n))) return '0';
        return Number(n).toLocaleString();
    }

    function formatDate(s) {
        if (!s) return '—';
        const d = new Date(s.replace(' ', 'T'));
        if (isNaN(d.getTime())) return s;
        return d.toLocaleString();
    }

    function timeAgo(s) {
        if (!s) return '—';
        const d = new Date(s.replace(' ', 'T'));
        const diff = (Date.now() - d.getTime()) / 1000;
        if (diff < 5) return 'just now';
        if (diff < 60) return `${Math.floor(diff)}s ago`;
        if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
        if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
        return d.toLocaleDateString();
    }

    function debounce(fn, ms = 200) {
        let t;
        return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
    }

    function setButtonLoading(btn, loading) {
        if (!btn) return;
        if (loading) {
            btn.dataset.originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="spinner"></span> Loading…`;
        } else {
            btn.disabled = false;
            if (btn.dataset.originalHtml) btn.innerHTML = btn.dataset.originalHtml;
        }
    }

    function qs(sel, root = document) { return root.querySelector(sel); }
    function qsa(sel, root = document) { return [...root.querySelectorAll(sel)]; }

    return {
        toast, modal, confirm,
        escapeHtml, formatNumber, formatDate, timeAgo, debounce,
        setButtonLoading, qs, qsa,
    };
})();

window.UI = UI;