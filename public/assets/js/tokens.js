(async function () {
    const boot = await App.init();
    if (!boot) return;

    const bodyEl = document.getElementById('tokens-body');
    const filterSel = document.getElementById('status-filter');
    let cache = [];

    async function load() {
        const status = filterSel.value;
        const url = status ? `/api/tokens.php?status=${encodeURIComponent(status)}` : '/api/tokens.php';
        const res = await API.get(url);
        if (!res.ok) {
            bodyEl.innerHTML = `<div class="empty-state"><h3>Error</h3><p>${UI.escapeHtml(res.message || 'Load failed')}</p></div>`;
            return;
        }
        cache = res.tokens || [];
        updateStats(res.stats);
        render();
    }

    function updateStats(s) {
        document.getElementById('s-total').textContent = s.total;
        document.getElementById('s-used').textContent = s.used;
        document.getElementById('s-unused').textContent = s.unused;
        document.getElementById('s-revoked').textContent = s.revoked;
    }

    function render() {
        if (cache.length === 0) {
            bodyEl.innerHTML = `
                <div class="empty-state">
                    <span class="emoji">🎫</span>
                    <h3>No tokens yet</h3>
                    <p>Generate tokens to hand out to voters.</p>
                </div>
            `;
            return;
        }
        bodyEl.innerHTML = `
            <div style="overflow-x:auto;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Code</th>
                            <th>Label</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Used / Revoked</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        ${cache.map(rowHtml).join('')}
                    </tbody>
                </table>
            </div>
        `;
        bodyEl.querySelectorAll('[data-id]').forEach(tr => {
            const id = Number(tr.dataset.id);
            tr.querySelector('[data-act="label"]')?.addEventListener('click', () => editLabel(id));
            tr.querySelector('[data-act="revoke"]')?.addEventListener('click', () => revoke(id));
            tr.querySelector('[data-act="regenerate"]')?.addEventListener('click', () => regenerate(id));
        });
    }

    function rowHtml(t) {
        const statusClass = t.status === 'used' ? 'badge-info' : t.status === 'revoked' ? 'badge-danger' : 'badge-success';
        const codeClass = t.status === 'used' ? 'token-used' : t.status === 'revoked' ? 'token-revoked' : '';
        const actions = [];
        actions.push(`<button class="btn btn-ghost btn-sm" data-act="label">Edit label</button>`);
        if (t.status !== 'used' && t.status !== 'revoked') {
            actions.push(`<button class="btn btn-ghost btn-sm" data-act="regenerate">Regenerate</button>`);
            actions.push(`<button class="btn btn-ghost btn-sm" style="color:var(--danger);" data-act="revoke">Revoke</button>`);
        }
        const timeInfo = t.used_at ? `Used ${UI.formatDate(t.used_at)}`
                       : t.revoked_at ? `Revoked ${UI.formatDate(t.revoked_at)}`
                       : '—';
        return `
            <tr data-id="${t.id}">
                <td class="muted">#${t.id}</td>
                <td><span class="token-code ${codeClass}">${UI.escapeHtml(t.code)}</span></td>
                <td>${t.label ? UI.escapeHtml(t.label) : '<span class="faint">—</span>'}</td>
                <td><span class="badge ${statusClass}">${t.status}</span></td>
                <td class="muted">${UI.formatDate(t.created_at)}</td>
                <td class="muted">${timeInfo}</td>
                <td style="white-space:nowrap;">${actions.join(' ')}</td>
            </tr>
        `;
    }

    function editLabel(id) {
        const t = cache.find(x => x.id === id);
        const m = UI.modal({
            title: 'Edit label',
            body: `<div class="field"><label class="label">Label</label><input class="input" id="f-label" value="${UI.escapeHtml(t.label || '')}" placeholder="Optional name/note for manual accreditation"></div>`,
            footer: `<button class="btn btn-secondary" data-act="cancel">Cancel</button><button class="btn" data-act="save">Save</button>`,
        });
        m.query('[data-act="cancel"]').addEventListener('click', m.close);
        m.query('[data-act="save"]').addEventListener('click', async () => {
            const label = m.query('#f-label').value.trim();
            const res = await API.post('/api/tokens.php', { action: 'label', id, label });
            if (!res.ok) { UI.toast(res.message || 'Failed.', 'error'); return; }
            m.close();
            UI.toast('Label updated.', 'success');
            load();
        });
    }

    async function revoke(id) {
        const ok = await UI.confirm({ title: 'Revoke token?', message: 'This token will no longer be usable for voting.', confirmLabel: 'Revoke', danger: true });
        if (!ok) return;
        const res = await API.post('/api/tokens.php', { action: 'revoke', id });
        if (!res.ok) { UI.toast(res.message || 'Failed.', 'error'); return; }
        UI.toast('Token revoked.', 'success');
        load();
    }

    async function regenerate(id) {
        const ok = await UI.confirm({ title: 'Regenerate token?', message: 'Old token will be revoked and a new code will be issued. Label is preserved.', confirmLabel: 'Regenerate' });
        if (!ok) return;
        const res = await API.post('/api/tokens.php', { action: 'regenerate', id });
        if (!res.ok) { UI.toast(res.message || 'Failed.', 'error'); return; }
        UI.toast(`New code: ${res.token.code}`, 'success', 6000);
        load();
    }

    function openGenerate() {
        const m = UI.modal({
            title: 'Generate tokens',
            body: `
                <div class="field">
                    <label class="label">How many?</label>
                    <input class="input" type="number" id="f-count" min="1" max="500" value="10">
                    <div class="field-hint">Each token is one-time use. Codes are unique (prefix from Settings).</div>
                </div>
            `,
            footer: `<button class="btn btn-secondary" data-act="cancel">Cancel</button><button class="btn" data-act="gen">Generate</button>`,
        });
        m.query('[data-act="cancel"]').addEventListener('click', m.close);
        const genBtn = m.query('[data-act="gen"]');
        genBtn.addEventListener('click', async () => {
            const count = Math.max(1, Math.min(500, Number(m.query('#f-count').value) || 1));
            UI.setButtonLoading(genBtn, true);
            const res = await API.post('/api/tokens.php', { action: 'generate', count });
            UI.setButtonLoading(genBtn, false);
            if (!res.ok) { UI.toast(res.message || 'Generation failed.', 'error'); return; }
            m.close();
            UI.toast(`${res.created.length} token${res.created.length !== 1 ? 's' : ''} generated.`, 'success');
            load();
        });
    }

    function printSlips() {
        if (!cache.length) { UI.toast('No tokens to print.', 'error'); return; }
        const w = window.open('', '_blank', 'width=800,height=600');
        const rows = cache.map(t => `
            <div class="slip">
                <div class="slip-code">${UI.escapeHtml(t.code)}</div>
                <div class="slip-label">${t.label ? UI.escapeHtml(t.label) : ''}</div>
                <div class="slip-note">Kingrem · Coordinator · 2027</div>
            </div>
        `).join('');
        w.document.write(`
            <!DOCTYPE html>
            <html><head><title>Token slips</title>
            <style>
                body { font-family: system-ui, Arial; padding: 12mm; }
                .slip {
                    border: 1px dashed #999; border-radius: 8px;
                    padding: 10px; margin-bottom: 10px;
                    page-break-inside: avoid;
                }
                .slip-code { font-family: monospace; font-size: 18px; font-weight: 700; letter-spacing: 2px; }
                .slip-label { margin-top: 4px; font-size: 14px; }
                .slip-note { margin-top: 4px; font-size: 11px; color: #666; }
                @media print { body { padding: 6mm; } }
            </style></head><body>${rows}</body></html>
        `);
        w.document.close();
        w.focus();
        setTimeout(() => w.print(), 200);
    }

    document.getElementById('generate-btn').addEventListener('click', openGenerate);
    document.getElementById('print-btn').addEventListener('click', printSlips);
    filterSel.addEventListener('change', load);

    load();
})();