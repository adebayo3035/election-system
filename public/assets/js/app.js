/* ============================================================
   app.js — shared admin shell bootstrap
   - Redirects to login if not authenticated
   - Loads settings, applies brand color + logo
   - Renders sidebar nav with active state
   - Shows current election in sidebar
   - Logout handler
   ============================================================ */

const App = (() => {
    let currentAdmin = null;
    let settings = {};
    let currentElection = null;

    async function init({ requireAuth = true } = {}) {
        const me = await API.get('/api/auth/me.php');
        if (!me.ok) {
            UI.toast('Could not verify session. Try reloading.', 'error');
            return null;
        }
        API.setCsrf(me.csrf_token);

        if (requireAuth && !me.authenticated) {
            window.location.replace('login.html');
            return null;
        }
        currentAdmin = me.admin;

        if (currentAdmin) {
            const s = await API.get('/api/settings.php');
            if (s.ok) {
                settings = s.settings;
                applySettings();
            }
            // Try to fetch the current election for the sidebar indicator
            try {
                const el = await API.get('/api/election.php');
                if (el.ok) currentElection = el.election;
            } catch (_) { /* ignore */ }
            renderSidebar();
            renderSidebarElection();
        }
        return { me, admin: currentAdmin, settings, election: currentElection };
    }

    function applySettings() {
        if (settings.brand_color) {
            document.documentElement.style.setProperty('--brand', settings.brand_color);
        }
        const logoEl = document.querySelector('.brand-logo');
        if (logoEl) {
            if (settings.team_logo) {
                logoEl.innerHTML = `<img src="${API.BASE}/${settings.team_logo}" alt="logo">`;
            } else {
                logoEl.textContent = (settings.team_name || 'K').slice(0, 1).toUpperCase();
            }
        }
        const nameEl = document.querySelector('.admin-name');
        if (nameEl && currentAdmin) nameEl.textContent = currentAdmin.name;

        const teamEl = document.querySelector('.brand-name');
        if (teamEl && settings.team_name) teamEl.textContent = settings.team_name;
    }

    function renderSidebar() {
        const path = window.location.pathname;
        const items = [
            { href: 'dashboard.html',  label: 'Dashboard',  icon: '▦' },
            { href: 'candidates.html', label: 'Candidates', icon: '👤' },
            { href: 'tokens.html',     label: 'Tokens',     icon: '🎫' },
            { href: 'monitor.html',    label: 'Monitor',    icon: '◉' },
            { href: 'results.html',    label: 'Results',    icon: '🏆' },
            { href: 'elections.html',  label: 'Elections',  icon: '🗂' },
            { href: 'settings.html',   label: 'Settings',   icon: '⚙' },
        ];
        const nav = document.getElementById('sidebar-nav');
        if (!nav) return;
        nav.innerHTML = items.map(it => {
            const active = path.endsWith(it.href) ? 'active' : '';
            return `<a href="${it.href}" class="nav-item ${active}">
                <span class="nav-icon">${it.icon}</span>
                <span>${it.label}</span>
            </a>`;
        }).join('');
    }

    function renderSidebarElection() {
        const wrap = document.getElementById('sidebar-election');
        if (!wrap) return;
        if (!currentElection) {
            wrap.innerHTML = '';
            return;
        }
        const e = currentElection;
        const typeLabel = e.type === 'by_election' ? 'By-election' : 'General';
        const statusClass = e.status === 'active' ? 'badge-success'
                         : e.status === 'ended'  ? 'badge-danger'
                         : 'badge';
        wrap.innerHTML = `
            <div class="sidebar-election-inner">
                <div class="faint" style="font-size:10px;text-transform:uppercase;letter-spacing:0.06em;margin-bottom:4px;">Current election</div>
                <div style="color:#fff;font-weight:600;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${UI.escapeHtml(e.title)}">
                    ${UI.escapeHtml(e.title)}
                </div>
                <div style="margin-top:6px;">
                    <span class="badge ${statusClass}" style="font-size:10px;padding:2px 6px;">${UI.escapeHtml(e.status)}</span>
                    <span class="faint" style="font-size:11px;margin-left:4px;">${typeLabel} · ${e.year}</span>
                </div>
            </div>
        `;
    }

    async function logout() {
        try {
            await API.post('/api/auth/logout.php');
        } catch (err) {
            console.warn('[app] logout API failed', err);
        }
        window.location.replace('login.html');
    }

    function getSettings() { return settings; }
    function getAdmin() { return currentAdmin; }
    function getCurrentElection() { return currentElection; }

    return { init, logout, getSettings, getAdmin, getCurrentElection, applySettings, renderSidebar, renderSidebarElection };
})();

window.App = App;

// ---- Sidebar / logout binding ----
document.addEventListener('DOMContentLoaded', () => {
    document.addEventListener('click', async (e) => {
        const trigger = e.target.closest('[data-action="logout"]');
        if (!trigger) return;
        e.preventDefault();
        if (trigger.dataset.busy === '1') return;
        trigger.dataset.busy = '1';
        trigger.style.opacity = '0.6';
        trigger.style.pointerEvents = 'none';
        await App.logout();
    });
});