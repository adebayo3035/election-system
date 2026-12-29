(async function () {
    const boot = await App.init();
    if (!boot) return;

    const ids = [
        'team_name', 'election_title', 'election_year', 'token_prefix',
        'brand_color', 'team_logo', 'monitor_poll_seconds', 'kiosk_reset_seconds',
        'results_visibility', 'candidate_photo_required',
    ];

    async function load() {
        const res = await API.get('/api/settings.php');
        if (!res.ok) { UI.toast('Could not load settings.', 'error'); return; }
        const s = res.settings;
        ids.forEach(k => {
            const el = document.getElementById('s-' + k);
            if (!el) return;
            if (el.type === 'checkbox') {
                el.checked = String(s[k]) === '1' || s[k] === true;
            } else {
                el.value = s[k] ?? '';
            }
        });
        const picker = document.getElementById('s-brand_color_picker');
        picker.value = /^#[0-9a-f]{6}$/i.test(s.brand_color || '') ? s.brand_color : '#0ea5e9';
    }

    async function save() {
        const payload = {};
        ids.forEach(k => {
            const el = document.getElementById('s-' + k);
            if (!el) return;
            if (el.type === 'checkbox') payload[k] = el.checked;
            else payload[k] = el.value;
        });
        const btn = document.getElementById('save-btn');
        UI.setButtonLoading(btn, true);
        const res = await API.post('/api/settings.php', payload);
        UI.setButtonLoading(btn, false);
        if (!res.ok) { UI.toast(res.message || 'Save failed.', 'error'); return; }
        UI.toast('Settings saved.', 'success');
        // Re-apply brand color + logo
        if (res.settings.brand_color) {
            document.documentElement.style.setProperty('--brand', res.settings.brand_color);
        }
        App.applySettings();
    }

    document.getElementById('save-btn').addEventListener('click', save);
    document.getElementById('reload-btn').addEventListener('click', load);

    // Color picker sync
    document.getElementById('s-brand_color_picker').addEventListener('input', (e) => {
        document.getElementById('s-brand_color').value = e.target.value;
    });
    document.getElementById('s-brand_color').addEventListener('input', (e) => {
        if (/^#[0-9a-f]{6}$/i.test(e.target.value)) {
            document.getElementById('s-brand_color_picker').value = e.target.value;
        }
    });

    // Invite code generation
    document.getElementById('gen-invite-btn').addEventListener('click', async () => {
        const hours = Number(document.getElementById('invite-hours').value) || 0;
        const payload = {};
        if (hours > 0) payload.expires_in_hours = hours;
        const res = await API.post('/api/invites.php', payload);
        if (!res.ok) { UI.toast(res.message || 'Could not generate invite.', 'error'); return; }
        const inv = res.invite;
        document.getElementById('invite-result').innerHTML = `
            <div class="card card-pad" style="background:var(--brand-50);border-color:var(--brand);">
                <div class="muted mb-1" style="font-size:13px;">Share this code once:</div>
                <div class="token-code" style="font-size:16px;padding:8px 14px;">${UI.escapeHtml(inv.code)}</div>
                ${inv.expires_at ? `<div class="faint mt-1" style="font-size:12px;">Expires: ${UI.formatDate(inv.expires_at)}</div>` : '<div class="faint mt-1" style="font-size:12px;">No expiry</div>'}
            </div>
        `;
        UI.toast('Invite code generated.', 'success');
    });

    load();
})();