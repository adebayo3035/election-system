/* ============================================================
   dashboard.js — current election dashboard + lifecycle actions
   - Reads ?election_id= for viewing a specific election (archive)
   - Shows lifecycle actions based on status
   - Adds "Start new election" button when ended
   ============================================================ */

(async function () {
    const boot = await App.init();
    if (!boot) return;

    const params = new URLSearchParams(window.location.search);
    const requestedId = params.get('election_id');

    async function load() {
        const url = requestedId ? `/api/election.php?election_id=${requestedId}` : '/api/election.php';
        const res = await API.get(url);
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
        const typeLabel = el.type === 'by_election' ? 'By-election' : 'General';
        document.getElementById('election-meta').textContent =
            `${el.title} · ${el.year} · ${typeLabel}`;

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

        renderLifecycle(el, candidates, stats);
    }

    function renderLifecycle(el, candidates, stats) {
        const wrap = document.getElementById('lifecycle-actions');
        const status = el.status;
        const eid = el.id;

        if (status === 'draft') {
            const checks = [
                { ok: candidates.length >= 2, text: `At least 2 candidates (${candidates.length})` },
                { ok: true, text: 'Coordinator position exists' },
                { ok: stats.tokens.total >= 1, text: `At least 1 token (${stats.tokens.total})` },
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
                const r = await API.post('/api/election.php', { action: 'start', election_id: eid });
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
                    <a href="vote/" target="_blank" class="btn btn-secondary">Open kiosk ↗</a>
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
                const r = await API.post('/api/election.php', { action: 'end', election_id: eid });
                if (!r.ok) { UI.toast(r.message || 'Could not end election.', 'error'); return; }
                UI.toast('Election ended. Results are ready.', 'success');
                load();
            });
        } else if (status === 'ended') {
            wrap.innerHTML = `
                <p class="muted mb-2">The election is closed. Results have been finalized.</p>
                <div class="row">
                    <a href="results.html?election_id=${eid}" class="btn">View results</a>
                    <button class="btn btn-secondary" id="new-election-btn">Start new election →</button>
                </div>
            `;
            document.getElementById('new-election-btn').addEventListener('click', openNewElectionModal);
        }
    }

    function openNewElectionModal() {
        const current = boot.election;
        const nextYear = (current?.year || new Date().getFullYear()) + 1;
        const defaultTitle = `${boot.settings?.team_name || 'Kingrem'} Executive Election ${nextYear}`;

        const m = UI.modal({
            title: 'Start new election',
            size: 'lg',
            body: `
                <div class="field">
                    <label class="label">Type</label>
                    <div class="row" style="gap:18px;">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="radio" name="etype" value="general" checked>
                            <span><strong>General Election</strong><br><span class="faint" style="font-size:12px;">Regular annual / scheduled election</span></span>
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="radio" name="etype" value="by_election">
                            <span><strong>By-Election</strong><br><span class="faint" style="font-size:12px;">Off-cycle — e.g. a vacated position</span></span>
                        </label>
                    </div>
                </div>
                <div class="row" style="gap:12px;">
                    <div class="field flex-1">
                        <label class="label">Year</label>
                        <input class="input" type="number" id="f-year" value="${nextYear}" min="2020" max="2100">
                    </div>
                    <div class="field flex-1">
                        <label class="label">Title</label>
                        <input class="input" id="f-title" value="${UI.escapeHtml(defaultTitle)}">
                    </div>
                </div>
                <div class="field">
                    <label class="label">Description <span class="faint">(optional)</span></label>
                    <input class="input" id="f-description" placeholder="Short description">
                </div>
                <div class="field">
                    <label class="label">Notes <span class="faint">(optional)</span></label>
                    <textarea class="textarea" id="f-notes" placeholder="Internal notes"></textarea>
                </div>
                <div class="field-hint">
                    The current election stays archived. A new <strong>Coordinator</strong> position will be created automatically.
                </div>
            `,
            footer: `
                <button class="btn btn-secondary" data-act="cancel">Cancel</button>
                <button class="btn" data-act="create">Create election</button>
            `,
        });

        m.query('[data-act="cancel"]').addEventListener('click', m.close);
        const createBtn = m.query('[data-act="create"]');

        createBtn.addEventListener('click', async () => {
            const type = m.query('input[name="etype"]:checked').value;
            const year = Number(m.query('#f-year').value) || 0;
            const title = m.query('#f-title').value.trim();
            const description = m.query('#f-description').value.trim();
            const notes = m.query('#f-notes').value.trim();

            if (title.length < 3) { UI.toast('Title must be at least 3 characters.', 'error'); return; }
            if (year < 2020 || year > 2100) { UI.toast('Enter a valid year (2020–2100).', 'error'); return; }

            UI.setButtonLoading(createBtn, true);
            const res = await API.post('/api/elections.php', {
                action: 'create', type, year, title, description, notes,
            });
            UI.setButtonLoading(createBtn, false);

            if (!res.ok) {
                UI.toast(res.message || 'Could not create election.', 'error');
                return;
            }
            m.close();
            UI.toast('New election created.', 'success');
            // Reload to reflect the new draft election
            window.location.href = 'dashboard.html';
        });
    }

    load();
})();