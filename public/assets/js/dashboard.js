(async function () {
    const boot = await App.init();
    if (!boot) return;

    async function load() {
        const res = await API.get('/api/election.php');
        if (!res.ok) {
            UI.toast(res.message || 'Failed to load election.', 'error');
            return;
        }
        const el = res.election;
        const stats = res.stats;
        const candidates = res.candidates || [];

        // Status pill
        const statusEl = document.getElementById('election-status');
        statusEl.textContent = el.status.toUpperCase();
        statusEl.className = `election-status status-${el.status}`;

        // Meta
        document.getElementById('election-meta').textContent = `${el.title} · ${el.year}`;

        // Stats
        document.getElementById('stat-candidates').textContent = candidates.length;
        document.getElementById('stat-tokens').textContent = stats.tokens.total;
        document.getElementById('stat-tokens-sub').textContent =
            `${stats.tokens.used} used · ${stats.tokens.unused} unused · ${stats.tokens.revoked} revoked`;
        document.getElementById('stat-votes').textContent = stats.votes;
        const turnout = stats.tokens.total > 0
            ? ((stats.tokens.used / stats.tokens.total) * 100).toFixed(1)
            : '0.0';
        document.getElementById('stat-turnout').textContent = turnout + '%';
        document.getElementById('stat-turnout-sub').textContent =
            `${stats.tokens.used} of ${stats.tokens.total} tokens`;

        renderLifecycle(el, candidates);
    }

    function renderLifecycle(el, candidates) {
        const wrap = document.getElementById('lifecycle-actions');
        const status = el.status;

        if (status === 'draft') {
            const checks = [
                { ok: candidates.length >= 2, text: `At least 2 candidates (${candidates.length})` },
                { ok: true, text: 'Coordinator position exists' },
            ];
            wrap.innerHTML = `
                <p class="muted mb-2">Set up candidates and tokens, then start the election when ready.</p>
                <ul style="list-style:none;padding:0;margin:0 0 16px;font-size:14px;">
                    ${checks.map(c => `<li style="padding:4px 0;">${c.ok ? '✅' : '⚠️'} ${UI.escapeHtml(c.text)}</li>`).join('')}
                </ul>
                <div class="row">
                    <button class="btn" id="start-election-btn">Start election</button>
                    <a href="candidates.html" class="btn btn-secondary">Candidates</a>
                    <a href="tokens.html" class="btn btn-secondary">Tokens</a>
                </div>
            `;
            document.getElementById('start-election-btn').addEventListener('click', async () => {
                const ok = await UI.confirm({
                    title: 'Start election?',
                    message: 'Once started, candidates cannot be changed and voting opens immediately.',
                    confirmLabel: 'Start',
                });
                if (!ok) return;
                const r = await API.post('/api/election.php', { action: 'start' });
                if (!r.ok) { UI.toast(r.message || 'Could not start election.', 'error'); return; }
                UI.toast('Election is now ACTIVE.', 'success');
                load();
            });
        } else if (status === 'active') {
            wrap.innerHTML = `
                <p class="muted mb-2">Voting is live. Direct voters to the kiosk page with their token.</p>
                <div class="row">
                    <button class="btn btn-danger" id="end-election-btn">End election</button>
                    <a href="monitor.html" class="btn btn-secondary">Open monitor</a>
                </div>
            `;
            document.getElementById('end-election-btn').addEventListener('click', async () => {
                const ok = await UI.confirm({
                    title: 'End election?',
                    message: 'This will close voting, compute results, and declare a winner. This cannot be undone without a reset.',
                    confirmLabel: 'End election',
                    danger: true,
                });
                if (!ok) return;
                const r = await API.post('/api/election.php', { action: 'end' });
                if (!r.ok) { UI.toast(r.message || 'Could not end election.', 'error'); return; }
                UI.toast('Election ended. Results are ready.', 'success');
                load();
            });
        } else if (status === 'ended') {
            wrap.innerHTML = `
                <p class="muted mb-2">The election is closed. Results have been finalized.</p>
                <div class="row">
                    <a href="results.html" class="btn">View results</a>
                </div>
            `;
        }
    }

    load();
})();