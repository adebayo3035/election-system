/* ============================================================
   elections.js — elections archive + create
   ============================================================ */

(async function () {
    const boot = await App.init();
    if (!boot) return;

    const container = document.getElementById('elections-container');
    const newBtn = document.getElementById('new-election-btn');

    async function load() {
        container.innerHTML = `<div class="skeleton" style="height:180px;margin-top:10px;"></div>`;
        const res = await API.get('/api/elections.php');
        if (!res.ok) {
            container.innerHTML = `<div class="empty-state"><h3>Error</h3><p>${UI.escapeHtml(res.message || 'Load failed')}</p></div>`;
            return;
        }
        const list = res.elections || [];
        render(list);
    }

    function render(list) {
        if (list.length === 0) {
            container.innerHTML = `
                <div class="card"><div class="empty-state">
                    <span class="emoji">🗳️</span>
                    <h3>No elections yet</h3>
                    <p>Create your first election to get started.</p>
                </div></div>
            `;
            return;
        }
        // Mark the newest row (highest id) as "current"
        const newestId = list[0].id;
        container.innerHTML = `
            <div class="card">
                <div style="overflow-x:auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Year</th>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Votes</th>
                                <th>Started</th>
                                <th>Ended</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            ${list.map(e => rowHtml(e, e.id === newestId)).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        `;
        container.querySelectorAll('[data-election-id]').forEach(row => {
            const id = Number(row.dataset.electionId);
            const e = list.find(x => x.id === id);
            row.querySelector('[data-act="open"]')?.addEventListener('click', () => openElection(e));
            row.querySelector('[data-act="results"]')?.addEventListener('click', () => viewResults(e));
            row.querySelector('[data-act="delete"]')?.addEventListener('click', () => deleteDraft(e));
        });
    }

    function rowHtml(e, isNewest) {
        const statusClass = e.status === 'active' ? 'badge-success'
                         : e.status === 'ended'  ? 'badge-danger'
                         : 'badge';
        const typeBadge = e.type === 'by_election'
            ? `<span class="badge badge-warning">By-election</span>`
            : `<span class="badge badge-info">General</span>`;
        const currentTag = isNewest
            ? `<span class="badge badge-info" style="margin-left:6px;">current</span>`
            : '';

        const actions = [];
        if (e.status === 'draft') {
            actions.push(`<button class="btn btn-sm" data-act="open">Open</button>`);
            actions.push(`<button class="btn btn-ghost btn-sm" data-act="delete" style="color:var(--danger);">Delete</button>`);
        } else if (e.status === 'active') {
            actions.push(`<button class="btn btn-sm" data-act="open">Open</button>`);
            actions.push(`<button class="btn btn-secondary btn-sm" data-act="results">Results</button>`);
        } else {
            actions.push(`<button class="btn btn-secondary btn-sm" data-act="results">View results</button>`);
        }

        return `
            <tr data-election-id="${e.id}">
                <td><strong>${e.year}</strong></td>
                <td>
                    <div style="font-weight:600;">${UI.escapeHtml(e.title)}${currentTag}</div>
                    ${e.description ? `<div class="muted" style="font-size:12px;margin-top:2px;">${UI.escapeHtml(e.description)}</div>` : ''}
                </td>
                <td>${typeBadge}</td>
                <td><span class="badge ${statusClass}">${e.status}</span></td>
                <td class="mono">${e.votes_cast}/${e.tokens_total}</td>
                <td class="muted" style="font-size:12px;">${e.started_at ? UI.formatDate(e.started_at) : '—'}</td>
                <td class="muted" style="font-size:12px;">${e.ended_at ? UI.formatDate(e.ended_at) : '—'}</td>
                <td style="white-space:nowrap;">${actions.join(' ')}</td>
            </tr>
        `;
    }

    function openElection(e) {
        // Navigate to dashboard — dashboard always acts on current or specified election
        // Draft/active must be newest (Enforced by create rule) — navigate simple
        if (e.status === 'draft' || e.status === 'active') {
            // Only the current one can be draft/active (per our rule)
            // So safe to navigate to dashboard
            window.location.href = `dashboard.html?election_id=${e.id}`;
        } else {
            window.location.href = `results.html?election_id=${e.id}`;
        }
    }

    function viewResults(e) {
        window.location.href = `results.html?election_id=${e.id}`;
    }

    async function deleteDraft(e) {
        const ok = await UI.confirm({
            title: 'Delete draft election?',
            message: `This will permanently delete "${e.title}" along with any positions, candidates, and tokens set up under it. This cannot be undone.`,
            confirmLabel: 'Delete',
            danger: true,
        });
        if (!ok) return;
        const res = await API.post('/api/elections.php', { action: 'delete_draft', id: e.id });
        if (!res.ok) {
            UI.toast(res.message || 'Could not delete.', 'error');
            return;
        }
        UI.toast('Draft deleted.', 'success');
        load();
    }

    function openNewElectionModal() {
        // Check whether creation is blocked first
        const current = App.getCurrentElection();
        const blockedBy = current && current.status !== 'ended'
            ? `Currently ${current.status === 'active' ? 'active' : 'draft'}: "${current.title}". End ${current.status === 'active' ? 'it' : 'or delete it'} before creating a new election.`
            : null;

        if (blockedBy) {
            UI.toast(blockedBy, 'warning', 6000);
            return;
        }

        const nextYear = current ? (current.year || new Date().getFullYear()) + 1 : new Date().getFullYear() + 1;
        const defaultTitle = `${boot.settings?.team_name || 'Kingrem'} Executive Election ${nextYear}`;

        const m = UI.modal({
            title: 'Create new election',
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
                    <input class="input" id="f-description" placeholder="Short description of this election">
                </div>
                <div class="field">
                    <label class="label">Notes <span class="faint">(optional)</span></label>
                    <textarea class="textarea" id="f-notes" placeholder="Internal notes — e.g. why this by-election was called"></textarea>
                </div>
                <div class="field-hint">
                    A <strong>Coordinator</strong> position will be created automatically. You'll be able to add candidates and generate tokens next.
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
                action: 'create',
                type, year, title, description, notes,
            });
            UI.setButtonLoading(createBtn, false);

            if (!res.ok) {
                UI.toast(res.message || 'Could not create election.', 'error');
                return;
            }
            m.close();
            UI.toast('Election created.', 'success');
            // Navigate to dashboard to set it up
            window.location.href = 'dashboard.html';
        });
    }

    newBtn.addEventListener('click', openNewElectionModal);
    load();
})();